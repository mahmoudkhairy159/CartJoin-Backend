<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Invoice\App\Contracts\InvoiceLookupInterface;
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
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderAddress;
use Modules\Order\App\Models\OrderItem;
use Modules\Tenant\App\Models\Tenant;

class InvoiceService implements InvoiceServiceInterface, InvoiceLookupInterface
{
    public function __construct(
        protected readonly InvoiceRepository $invoiceRepository,
        protected readonly InvoiceNumberGeneratorInterface $numberGenerator,
    ) {}

    /**
     * Transcribe an order's frozen totals into a new, immutable, gaplessly
     * numbered invoice. Never recomputes order totals — every money value on
     * the invoice is copied verbatim from `orders`/`order_items` (REQ-078-
     * 001..004).
     *
     * Idempotent per (tenant_id, invoiceable): a second call for the same
     * order (e.g. a replayed queue job) returns the already-issued invoice
     * instead of allocating a second number.
     *
     * Number allocation (InvoiceNumberGenerator::next()) opens and commits
     * its own short transaction before this method opens its own separate
     * short transaction to persist the Invoice + InvoiceItems — the sequence
     * lock is never held across the (potentially larger) invoice insert, and
     * neither transaction nests inside the caller's payment-capture
     * transaction, which has already committed by the time a queued listener
     * runs this.
     */
    public function issueForOrder(Order $order): Invoice
    {
        $tenantId = (int) $order->tenant_id;

        $existing = $this->invoiceRepository->findByInvoiceable(Order::class, (int) $order->id, $tenantId);

        if ($existing !== null) {
            return $existing;
        }

        $invoiceNumber = $this->numberGenerator->next($tenantId, InvoiceSeries::STANDARD->value);

        return DB::transaction(function () use ($order, $tenantId, $invoiceNumber): Invoice {
            $billingSnapshot = $this->buildBillingSnapshot($order);
            $issuerSnapshot = $this->buildIssuerSnapshot($tenantId);

            $invoice = $this->invoiceRepository->create([
                'tenant_id' => $tenantId,
                'invoice_number' => $invoiceNumber,
                'series' => InvoiceSeries::STANDARD->value,
                'invoiceable_type' => Order::class,
                'invoiceable_id' => $order->id,
                'user_id' => $order->user_id,
                'currency_id' => $order->currency_id,
                'subtotal' => (string) $order->subtotal,
                'discount_total' => (string) $order->discount_total,
                'tax_total' => (string) $order->tax_total,
                'shipping_total' => (string) $order->shipping_total,
                'grand_total' => (string) $order->grand_total,
                'tax_rate' => $this->effectiveTaxRate($order),
                'billing_snapshot' => $billingSnapshot,
                'issuer_snapshot' => $issuerSnapshot,
                'status' => InvoiceStatus::PAID,
                'issued_at' => now(),
                'paid_at' => $order->paid_at ?? now(),
            ]);

            $this->transcribeItems($invoice, $order);

            InvoiceIssued::dispatch($invoice->fresh(['items']));

            return $invoice->fresh(['items']);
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
            $discountAmount = bcmul((string) $orderItem->unit_discount, (string) $quantity, 2);
            $taxAmount = bcmul((string) $orderItem->tax_amount, (string) $quantity, 2);
            $lineSubtotal = bcmul((string) $orderItem->unit_price, (string) $quantity, 2);
            $lineTotal = (string) $orderItem->line_total;

            $taxableBase = bcsub($lineSubtotal, $discountAmount, 2);
            $lineTaxRate = bccomp($taxableBase, '0', 2) === 0
                ? '0.00'
                : bcadd(bcmul(bcdiv($taxAmount, $taxableBase, 4), '100', 4), '0', 2);

            $invoiceItem = InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'order_item_id' => $orderItem->id,
                'product_id' => $orderItem->product_id,
                'vendor_id' => $orderItem->vendor_id,
                'sku' => $orderItem->sku,
                'quantity' => $quantity,
                'unit_price' => (string) $orderItem->unit_price,
                'line_subtotal' => $lineSubtotal,
                'discount_amount' => $discountAmount,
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

    protected function effectiveTaxRate(Order $order): string
    {
        $taxableBase = bcsub((string) $order->subtotal, (string) $order->discount_total, 2);

        if (bccomp($taxableBase, '0', 2) <= 0) {
            return '0.00';
        }

        return bcadd(bcmul(bcdiv((string) $order->tax_total, $taxableBase, 4), '100', 4), '0', 2);
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildBillingSnapshot(Order $order): array
    {
        $address = OrderAddress::where('order_id', $order->id)
            ->where('tenant_id', $order->tenant_id)
            ->where('type', 'billing')
            ->first();

        if ($address === null) {
            $address = OrderAddress::where('order_id', $order->id)
                ->where('tenant_id', $order->tenant_id)
                ->where('type', 'shipping')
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
            /** @var Invoice|null $locked */
            $locked = Invoice::where('id', $invoice->id)->lockForUpdate()->first();

            if ($locked === null || ! in_array($locked->status, InvoiceStatus::cancellableValues(), true)) {
                throw new InvalidInvoiceTransitionException(__('invoice::app.errors.not-cancellable'));
            }

            $locked->update([
                'status' => InvoiceStatus::CANCELLED,
            ]);

            Log::info('Invoice cancelled.', [
                'invoice_id' => $locked->id,
                'tenant_id' => $locked->tenant_id,
                'reason' => $reason,
            ]);

            return $locked->fresh();
        });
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

    /**
     * {@inheritDoc}
     */
    public function summaryForOrder(int $orderId, int $tenantId): ?array
    {
        $invoice = $this->invoiceRepository->findByInvoiceable(Order::class, $orderId, $tenantId);

        return $invoice === null ? null : $this->toSummary($invoice);
    }

    /**
     * {@inheritDoc}
     */
    public function summariesForOrders(array $orderIds, int $tenantId): array
    {
        if ($orderIds === []) {
            return [];
        }

        return Invoice::where('tenant_id', $tenantId)
            ->where('invoiceable_type', Order::class)
            ->whereIn('invoiceable_id', $orderIds)
            ->get()
            ->mapWithKeys(fn (Invoice $invoice): array => [(int) $invoice->invoiceable_id => $this->toSummary($invoice)])
            ->all();
    }

    /**
     * @return array{invoice_number: string, status: int, status_label: string, pdf_ready: bool}
     */
    protected function toSummary(Invoice $invoice): array
    {
        return [
            'invoice_number' => $invoice->invoice_number,
            'status' => $invoice->status?->value,
            'status_label' => $invoice->status?->label(),
            'pdf_ready' => ! empty($invoice->pdf_path),
        ];
    }
}
