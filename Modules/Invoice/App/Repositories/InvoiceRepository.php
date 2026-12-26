<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Repositories;

use App\Support\ApiPagination;
use App\Support\ListDateRange;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Invoice\App\Contracts\InvoiceRepositoryInterface;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;

class InvoiceRepository extends CustomBaseRepository implements InvoiceRepositoryInterface
{
    public function model(): string
    {
        return Invoice::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return Invoice::withDocumentStatus()->where('tenant_id', $tenantId)
            ->filter($filters)
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findById(int $id, int $tenantId): ?Invoice
    {
        return Invoice::withDocumentStatus()->where('id', $id)
            ->where('tenant_id', $tenantId)
            ->first();
    }

    public function detailForTenant(int $tenantId, int $invoiceId): ?Invoice
    {
        return Invoice::withDocumentStatus()->where('tenant_id', $tenantId)
            ->with([
                'items.translations',
                'orders' => fn ($orders) => $orders->where('orders.tenant_id', $tenantId),
                'user:id,name',
            ])->find($invoiceId);
    }

    /**
     * Platform-admin surface only — deliberately unscoped by tenant.
     */
    public function findGlobal(int $id): ?Invoice
    {
        return Invoice::withDocumentStatus()->with(['items.translations', 'orders'])->find($id);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        // Display-only enrichment: the admin list previously shipped bare
        // user_id/currency_id columns. The base resource reads the buyer name
        // and the currency code behind whenLoaded, so eager-load them here
        // (both are plain columns — no translatable access, no N+1).
        return Invoice::withDocumentStatus()->filter($filters)
            ->with(['user:id,name', 'currency:id,code'])
            ->latest()
            ->paginate(ApiPagination::limit($perPage));
    }

    public function create(array $data): Invoice
    {
        return Invoice::create($data);
    }

    public function findIssuedCheckout(int $tenantId, int $userId, string $idempotencyKey): ?Invoice
    {
        return Invoice::where('tenant_id', $tenantId)->where('user_id', $userId)
            ->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
    }

    public function findByInvoiceable(string $invoiceableType, int $invoiceableId, int $tenantId): ?Invoice
    {
        return Invoice::where('tenant_id', $tenantId)
            ->where('invoiceable_type', $invoiceableType)
            ->where('invoiceable_id', $invoiceableId)
            ->first();
    }

    /**
     * The buyer's purchase history.
     *
     * `orders` is eager-loaded because since 079-multi-vendor-checkout the
     * buyer has no direct Order surface: the invoice list is the only place
     * they can discover their per-vendor order ids and each order's own
     * fulfilment status. Those ids are what the order-scoped buyer actions on
     * other modules key off — `POST /invoices/{invoice}/orders/{order}/cancel`,
     * OrderReturn's `orders/{order}/returns`, Shipping's tracking — so
     * omitting the relation here leaves a list the buyer cannot act on.
     */
    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return Invoice::withDocumentStatus()->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->with([
                'currency:id,code',
                'orders' => fn ($orders) => $orders->where('orders.tenant_id', $tenantId)
                    ->where('orders.user_id', $userId)
                    ->with(['items', 'vendor.translations']),
            ])
            ->filter($filters)
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate(ApiPagination::limit($perPage));
    }

    public function findOrderForBuyer(Invoice $invoice, int $orderId): ?Order
    {
        return $invoice->orders()
            ->where('tenant_id', $invoice->tenant_id)
            ->where('user_id', $invoice->user_id)
            ->whereKey($orderId)
            ->first();
    }

    public function findForUser(int $userId, int $tenantId, int $invoiceId): ?Invoice
    {
        return Invoice::withDocumentStatus()->with(['payments.currency'])
            ->where('id', $invoiceId)
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->first();
    }

    public function detailForUser(int $userId, int $tenantId, int $invoiceId): ?Invoice
    {
        return Invoice::withDocumentStatus()->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->with([
                'items.translations',
                'orders' => fn ($orders) => $orders->where('orders.tenant_id', $tenantId)
                    ->where('orders.user_id', $userId)
                    ->with(['items', 'vendor.translations', 'addresses']),
                'currency',
                'payments' => fn ($payments) => $payments->where('payments.tenant_id', $tenantId)->with('currency'),
            ])->find($invoiceId);
    }

    /**
     * Vendor ownership scope: invoices → invoice_items, matched on the
     * denormalized invoice_items.vendor_id captured at issue time (never
     * re-joined through products, which may change owner later).
     */
    public function whereOwnedByVendor(int $vendorId, int $tenantId): Builder
    {
        return Invoice::where('tenant_id', $tenantId)
            ->whereIn('id', function ($query) use ($vendorId): void {
                $query->select('invoice_items.invoice_id')
                    ->from('invoice_items')
                    ->where('invoice_items.vendor_id', $vendorId);
            });
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = $this->whereOwnedByVendor($vendorId, $tenantId)
            ->with([
                'items' => fn ($query) => $query->where('vendor_id', $vendorId)
                    ->select('id', 'invoice_id', 'vendor_id', 'sku', 'quantity', 'unit_price', 'line_subtotal',
                        'discount_amount', 'tenant_coupon_funding', 'tax_amount', 'line_total')
                    ->with('translations:invoice_item_id,locale,name'),
                'orders' => fn ($query) => $query->where('vendor_id', $vendorId)->where('tenant_id', $tenantId)
                    ->select('id', 'invoice_id', 'shipping_total', 'coupon_discount', 'coupon_shipping_discount'),
                'currency' => fn ($query) => $query->select('id', 'code', 'symbol')
                    ->with('translations:currency_id,locale,name'),
            ])
            ->filter(array_intersect_key($filters, ['status' => true]));

        // An umbrella invoice may also carry another seller's orders.
        $reference = trim($filters['search'] ?? '');
        if ($reference !== '') {
            $pattern = '%'.$reference.'%';
            $query->where(fn (Builder $match) => $match->whereLike('invoice_number', $pattern)
                ->orWhereHas('orders', fn (Builder $orders) => $orders->where('tenant_id', $tenantId)
                    ->where('vendor_id', $vendorId)->whereLike('order_number', $pattern)));
        }
        if (isset($filters['issuedAtRange'])) {
            ListDateRange::apply($query, $filters['issuedAtRange'], 'invoices.issued_at');
        }

        return $query->latest()->paginate(ApiPagination::limit($perPage));
    }

    public function findForVendor(int $vendorId, int $tenantId, int $invoiceId): ?Invoice
    {
        return $this->whereOwnedByVendor($vendorId, $tenantId)
            ->with($this->vendorScopedRelations($vendorId))
            ->where('id', $invoiceId)
            ->first();
    }

    /**
     * Eager-loads `items` constrained to this vendor's own lines only — a
     * multi-vendor invoice must never leak another vendor's quantities or
     * amounts through the vendor surface (REQ-078-013).
     *
     * The constraint closure is deliberately left untyped: Eloquent hands an
     * eager-load constraint the *relation* instance (here a HasMany), not a
     * Builder, so a `Builder` type hint made every vendor-scoped invoice read
     * fatal with a TypeError — i.e. the redaction this method exists to
     * perform never ran at all.
     *
     * @return array<string, \Closure>
     */
    protected function vendorScopedItemsRelation(int $vendorId): array
    {
        return [
            'items' => fn ($query) => $query->where('vendor_id', $vendorId)->with('translations'),
        ];
    }

    /**
     * Everything the vendor invoice resource can render, each relation held
     * to the same vendor scope as `items`:
     *  - `orders` → this vendor's own child order on the umbrella invoice
     *    (079-multi-vendor-checkout: `orders.vendor_id` is the split key), so
     *    the invoice can link to an order the vendor is actually allowed to open.
     *  - `currency` → the money embed (unscoped; it is invoice-level reference
     *    data, not vendor data).
     *
     * BE-2 item 8: `payments` is deliberately NOT eager-loaded any more —
     * the vendor surface must not expose the invoice's payment trail at all
     * (the vendor resource no longer renders it, and eager-loading it would
     * only invite leaks).
     *
     * Added as a superset of vendorScopedItemsRelation() rather than widening
     * it, so the existing method keeps its single, auditable meaning.
     *
     * @return array<array-key, string|\Closure>
     */
    protected function vendorScopedRelations(int $vendorId): array
    {
        return array_merge($this->vendorScopedItemsRelation($vendorId), [
            'orders' => fn ($query) => $query->where('vendor_id', $vendorId),
            'currency.translations',
            // Umbrella invoice money trail (`payments.invoice_id`) —
            // invoice-level reference data like `currency`, not vendor-scoped
            // rows; the vendor PaymentResource redacts gateway identifiers.
            'payments',
        ]);
    }
}
