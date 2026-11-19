<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;
use Modules\Invoice\App\Contracts\InvoiceNumberGeneratorInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceNumberingReset;
use Modules\Invoice\App\Enums\InvoiceSeries;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Events\InvoiceIssued;
use Modules\Invoice\App\Exceptions\InvalidInvoiceTransitionException;
use Modules\Invoice\App\Jobs\RenderInvoicePdfJob;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\App\Models\InvoiceItem;
use Modules\Invoice\App\Models\InvoiceSetting;
use Modules\Invoice\App\Repositories\InvoiceRepository;
use Modules\Order\App\Contracts\CohortPurchasePlacementInterface;
use Modules\Order\App\Contracts\OrderOperationsPlacementInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderAddressTypeCode;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Services\FlashSalePaymentState;
use Modules\Tenant\App\Models\Tenant;

class InvoiceService implements InvoiceServiceInterface
{
    public function __construct(
        protected readonly InvoiceRepository $invoiceRepository,
        protected readonly InvoiceNumberGeneratorInterface $numberGenerator,
        protected readonly CohortPurchasePlacementInterface $cohortPlacement,
        protected readonly OrderOperationsPlacementInterface $operationsPlacement,
    ) {}

    /**
     * 079-multi-vendor-checkout: issues ONE umbrella invoice for N
     * vendor-split orders produced by a single checkout (N=1 for a
     * single-vendor cart — the same code path, not a special case). Never
     * recomputes a total — every money value on the invoice is the verbatim
     * `bcadd` sum of the passed orders' own already-frozen totals
     * (REQ-079-005).
     *
     * Called from inside `CheckoutService::checkout()`'s own transaction —
     * issuance now happens at checkout time, before payment, not as a
     * queued reaction to `PaymentSucceeded` (that was 078's model; see
     * `MarkInvoicePaidOnPaymentSucceeded` for what replaced
     * `IssueInvoiceOnOrderPaid`). Status starts at `ISSUED`, not `PAID` —
     * payment has not happened yet.
     *
     * Idempotent per (tenant_id, user_id, idempotency_key): a second call
     * by the same buyer with the same key returns the already-issued
     * invoice instead of allocating a second number. The scope includes
     * the buyer because checkout's own idempotency contract is per user —
     * a lookup on (tenant, key) alone would hand buyer B the invoice buyer
     * A issued under the same key. The DB-level unique constraint
     * `invoices_tenant_user_idempotency_unique` is the actual race guard;
     * the lookup here is a fast-path, not the sole protection.
     *
     * @param  list<Order>  $orders  Must be non-empty and share one tenant_id.
     */
    public function issueForOrders(array $orders, int $userId, string $idempotencyKey): Invoice
    {
        if ($orders === []) {
            throw new \InvalidArgumentException('issueForOrders() requires at least one order.');
        }

        $tenantId = (int) $orders[0]->tenant_id;

        foreach ($orders as $order) {
            if ((int) $order->tenant_id !== $tenantId || (int) $order->user_id !== $userId
                || (int) $order->currency_id !== (int) $orders[0]->currency_id) {
                throw new \InvalidArgumentException('Invoice orders must share the tenant, buyer and currency.');
            }
        }

        $existing = Invoice::where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $invoiceNumber = $this->numberGenerator->next($tenantId, InvoiceSeries::STANDARD->value);

        return DB::transaction(function () use ($orders, $tenantId, $userId, $idempotencyKey, $invoiceNumber): Invoice {
            $firstOrder = $orders[0];

            $subtotal = '0.00';
            $discountTotal = '0.00';
            $taxTotal = '0.00';
            $shippingTotal = '0.00';
            $grandTotal = '0.00';

            foreach ($orders as $order) {
                $subtotal = bcadd($subtotal, (string) $order->subtotal, 2);
                $discountTotal = bcadd($discountTotal, (string) $order->discount_total, 2);
                $taxTotal = bcadd($taxTotal, (string) $order->tax_total, 2);
                $shippingTotal = bcadd($shippingTotal, (string) $order->shipping_total, 2);
                $grandTotal = bcadd($grandTotal, (string) $order->grand_total, 2);
            }

            $billingSnapshot = $this->buildBillingSnapshot($firstOrder);
            $issuerSnapshot = $this->buildIssuerSnapshot($tenantId);

            $invoice = $this->invoiceRepository->create([
                'tenant_id' => $tenantId,
                'invoice_number' => $invoiceNumber,
                'series' => InvoiceSeries::STANDARD->value,
                'invoiceable_type' => null,
                'invoiceable_id' => null,
                'user_id' => $userId,
                'idempotency_key' => $idempotencyKey,
                'currency_id' => $firstOrder->currency_id,
                'subtotal' => $subtotal,
                'discount_total' => $discountTotal,
                'tax_total' => $taxTotal,
                'shipping_total' => $shippingTotal,
                'grand_total' => $grandTotal,
                'tax_rate' => $this->blendedTaxRate($subtotal, $discountTotal, $taxTotal),
                'billing_snapshot' => $billingSnapshot,
                'issuer_snapshot' => $issuerSnapshot,
                'status' => InvoiceStatus::ISSUED,
                'issued_at' => now(),
            ]);

            foreach ($orders as $order) {
                $this->transcribeItems($invoice, $order);
                Order::where('tenant_id', $tenantId)->where('id', $order->id)->update(['invoice_id' => $invoice->id]);
                $this->cohortPlacement->attachInvoice($tenantId, (int) $order->id, (int) $invoice->id);
            }

            // Freeze the checkout's original group in the same transaction; bulk linking bypasses Order observers.
            foreach (array_chunk($orders, 200) as $placementBatch) {
                $this->operationsPlacement->bindInvoice($tenantId, array_map(fn (Order $order): int => (int) $order->id, $placementBatch), (int) $invoice->id);
            }

            InvoiceIssued::dispatch($invoice->fresh(['items', 'orders']));

            return $invoice->fresh(['items', 'orders']);
        });
    }

    /**
     * @return list<InvoiceItem>
     */
    protected function transcribeItems(Invoice $invoice, Order $order): array
    {
        $items = [];

        /** @var OrderItem $orderItem */
        foreach (OrderItem::where('order_id', $order->id)->where('tenant_id', $order->tenant_id)->get() as $orderItem) {
            $quantity = (int) $orderItem->quantity;
            $hasExactAllocation = (int) $order->pricing_snapshot_version === 3;
            if ($hasExactAllocation) {
                $discountAmount = bcadd((string) $orderItem->checkout_line_discount, (string) $orderItem->coupon_discount, 2);
                $taxAmount = (string) $orderItem->checkout_tax_total;
                $lineSubtotal = (string) $orderItem->checkout_base_total;
            } elseif ($orderItem->checkout_price_snapshot !== null) {
                $price = $orderItem->checkout_price_snapshot;
                $discountAmount = bcadd($price['discount'], $price['coupon'], 2);
                $taxAmount = $price['tax'];
                $lineSubtotal = $price['base'];
            } else {
                $discountAmount = bcmul((string) $orderItem->unit_discount, (string) $quantity, 2);
                $taxAmount = bcmul((string) $orderItem->tax_amount, (string) $quantity, 2);
                $lineSubtotal = bcmul((string) $orderItem->unit_price, (string) $quantity, 2);
            }
            $lineTotal = (string) $orderItem->line_total;

            $taxableBase = bcsub($lineSubtotal, $discountAmount, 2);
            $lineTaxRate = bccomp($taxableBase, '0', 2) === 0
                ? '0.00'
                : bcadd(bcmul(bcdiv($taxAmount, $taxableBase, 4), '100', 4), '0', 2);

            $invoiceItem = InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'order_item_id' => $orderItem->id,
                'product_id' => $orderItem->product_id,
                'vendor_id' => $orderItem->vendor_id ?? $order->vendor_id,
                'sku' => $orderItem->sku,
                'quantity' => $quantity,
                'unit_price' => (string) $orderItem->unit_price,
                'line_subtotal' => $lineSubtotal,
                'discount_amount' => $discountAmount,
                'coupon_discount' => $orderItem->coupon_discount,
                'tenant_coupon_funding' => $orderItem->tenant_coupon_funding,
                'tax_amount' => $taxAmount,
                'line_total' => $lineTotal,
                'tax_rate' => $lineTaxRate,
            ]);

            $name = $orderItem->product_name ?? $orderItem->sku;

            foreach (config('translatable.locales', ['en', 'ar']) as $locale) {
                $invoiceItem->translateOrNew($locale)->name = $name;
                $invoiceItem->translateOrNew($locale)->description = $orderItem->variant_name;
            }

            $invoiceItem->save();

            $items[] = $invoiceItem;
        }

        return $items;
    }

    /**
     * A single headline rate blended across every order on the invoice —
     * a display convenience only; `invoice_items.tax_rate` (per-line,
     * transcribed in `transcribeItems()`) is what actually matters for tax
     * reporting.
     */
    protected function blendedTaxRate(string $subtotal, string $discountTotal, string $taxTotal): string
    {
        $taxableBase = bcsub($subtotal, $discountTotal, 2);

        if (bccomp($taxableBase, '0', 2) <= 0) {
            return '0.00';
        }

        return bcadd(bcmul(bcdiv($taxTotal, $taxableBase, 4), '100', 4), '0', 2);
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildBillingSnapshot(Order $order): array
    {
        $address = OrderAddress::where('order_id', $order->id)
            ->where('tenant_id', $order->tenant_id)
            ->where('type', OrderAddressTypeCode::BILLING->value)
            ->first();

        if ($address === null) {
            $address = OrderAddress::where('order_id', $order->id)
                ->where('tenant_id', $order->tenant_id)
                ->where('type', OrderAddressTypeCode::SHIPPING->value)
                ->first();
        }

        return [
            'name' => $address ? trim(($address->first_name ?? '').' '.($address->last_name ?? '')) : null,
            'phone' => $address?->phone,
            'address_line_1' => $address?->address_line_1,
            'address_line_2' => $address?->address_line_2,
            'city' => $address?->city,
            'state' => $address?->state,
            'country' => $address?->country,
            'postal_code' => $address?->postal_code,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildIssuerSnapshot(int $tenantId): array
    {
        $settings = InvoiceSetting::where('tenant_id', $tenantId)->first();
        $tenant = Tenant::find($tenantId);

        return [
            'legal_name' => $settings?->legal_name ?? $tenant?->name,
            'tax_registration_number' => $settings?->tax_registration_number,
            'billing_address' => $settings?->billing_address,
            'email' => $tenant?->email,
            'phone' => $tenant?->phone,
            'footer_terms' => $settings?->footer_terms,
            'logo_path' => $settings?->logo_path,
        ];
    }

    /**
     * Cancel a draft/issued invoice. Once an invoice has reached `paid` (or
     * later), its financial state is authoritative and immutable — the only
     * remaining lifecycle is credit notes, never cancellation (REQ-078-007).
     */
    public function cancel(Invoice $invoice, string $reason): Invoice
    {
        return DB::transaction(function () use ($invoice, $reason): Invoice {
            DB::table('tenants')->where('id', $invoice->tenant_id)->lockForUpdate()->first();
            /** @var Invoice|null $locked */
            $locked = Invoice::where('tenant_id', $invoice->tenant_id)->whereKey($invoice->id)->lockForUpdate()->first();

            // `status` is cast to InvoiceStatus — compare its backing value
            // against the int list, never the enum instance itself.
            if ($locked === null || ! in_array($locked->status->value, InvoiceStatus::cancellableValues(), true)) {
                throw new InvalidInvoiceTransitionException(__('invoice::app.errors.not-cancellable'));
            }

            $this->cancelOpenFlashOrders($locked, $reason);

            $locked->update([
                'status' => InvoiceStatus::CANCELLED,
            ]);

            if (app()->bound(CouponRedemptionServiceInterface::class)) {
                app(CouponRedemptionServiceInterface::class)->reconcileForInvoice((int) $locked->tenant_id, (int) $locked->id);
            }

            Log::info('Invoice cancelled.', [
                'invoice_id' => $locked->id,
                'tenant_id' => $locked->tenant_id,
                'reason' => $reason,
            ]);

            return $locked->fresh();
        });
    }

    private function cancelOpenFlashOrders(Invoice $invoice, string $reason): void
    {
        if (! app()->bound(FlashSaleAllocationInterface::class)) {
            return;
        }

        $tenantId = (int) $invoice->tenant_id;
        $orders = $invoice->orders()->where('tenant_id', $tenantId)->orderBy('id')->get();
        $ids = $orders->modelKeys();
        if (! app(FlashSaleAllocationInterface::class)->hasHeldAllocations($tenantId, $ids)) {
            return;
        }

        $payments = app(FlashSalePaymentState::class);
        if ($payments->isUnresolved($tenantId, (int) $invoice->id) || $payments->hasCapture($tenantId, (int) $invoice->id)) {
            throw new InvalidInvoiceTransitionException(__('invoice::app.checkout.flash-payment-pending'));
        }
        $payments->cancelUnfundedManualAttempts($tenantId, (int) $invoice->id);
        foreach ($orders as $order) {
            if (app(OrderServiceInterface::class)->failOrder($order, $reason)->status !== OrderStatus::CANCELLED) {
                throw new InvalidInvoiceTransitionException(__('invoice::app.errors.not-cancellable'));
            }
        }
    }

    /**
     * Dispatch async PDF rendering for the invoice (REQ-078-012, REQ-078-
     * 015). Returns the queued job's tracking id — callers use this only for
     * observability; readiness is polled via `invoices.pdf_path`.
     */
    public function render(Invoice $invoice): string
    {
        $jobId = (string) Str::uuid();

        RenderInvoicePdfJob::dispatch($invoice->id, $jobId)->onQueue('default');

        return $jobId;
    }

    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->invoiceRepository->list($tenantId, $filters, $perPage);
    }

    public function findForTenant(int $tenantId, int $invoiceId): ?Invoice
    {
        return $this->invoiceRepository->findById($invoiceId, $tenantId);
    }

    public function findGlobal(int $invoiceId): ?Invoice
    {
        return $this->invoiceRepository->findGlobal($invoiceId);
    }

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->invoiceRepository->listGlobal($filters, $perPage);
    }

    public function findForUser(int $userId, int $tenantId, int $invoiceId): ?Invoice
    {
        return $this->invoiceRepository->findForUser($userId, $tenantId, $invoiceId);
    }

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->invoiceRepository->listForUser($userId, $tenantId, $filters, $perPage);
    }

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->invoiceRepository->listForVendor($vendorId, $tenantId, $filters, $perPage);
    }

    public function findForVendor(int $vendorId, int $tenantId, int $invoiceId): ?Invoice
    {
        return $this->invoiceRepository->findForVendor($vendorId, $tenantId, $invoiceId);
    }

    public function getOrCreateSettings(int $tenantId): InvoiceSetting
    {
        return InvoiceSetting::firstOrCreate(
            ['tenant_id' => $tenantId],
            ['is_enabled' => 1, 'numbering_reset' => InvoiceNumberingReset::MONTHLY->value],
        );
    }

    public function updateSettings(int $tenantId, array $data): InvoiceSetting
    {
        $settings = $this->getOrCreateSettings($tenantId);
        $settings->update($data);

        return $settings->fresh();
    }
}
