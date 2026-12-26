<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\App\Models\InvoiceSetting;
use Modules\Order\App\Models\Order;

interface InvoiceServiceInterface
{
    /**
     * 079-multi-vendor-checkout: issues ONE umbrella invoice for the N
     * vendor-split orders produced by a single checkout (REQ-079-001..005).
     * Never recomputes an order's totals — every invoice total is the
     * verbatim sum of the passed orders' own totals. Idempotent per
     * (tenant_id, user_id, idempotency_key) — a second call by the SAME
     * buyer with the same key returns the already-issued invoice instead of
     * creating a duplicate; a different buyer reusing the key gets their
     * own invoice (matches checkout's per-user idempotency scope).
     *
     * @param  list<Order>  $orders  Must be non-empty and share one tenant_id.
     */
    public function issueForOrders(array $orders, int $userId, string $idempotencyKey): Invoice;

    /**
     * BE-2 item 1: assign the legal number and identity to a numberless
     * DRAFT invoice (gapless allocation under the generator's locks,
     * `issued_at`, billing/issuer snapshots, `due_at` from the tenant's
     * `invoice_settings.due_days`, status → ISSUED). Idempotent: an
     * invoice that already has a number is returned untouched, so every
     * settlement path may call it unconditionally.
     */
    public function finalize(Invoice $invoice): Invoice;

    /**
     * BE-2 item 2: recompute `amount_paid` / `amount_credited` /
     * `amount_due` from the payments and credit notes. Must be called
     * inside the caller's locked transaction. Also invalidates a cached
     * PDF when the printed amounts change.
     */
    public function recalculateAmounts(Invoice $invoice): Invoice;

    /**
     * Cancel a draft/issued invoice. Throws a domain exception once the
     * invoice has reached `paid` or later (REQ-078-007). `$actor` is the
     * polymorphic canceller (null for system-triggered cancels) and is
     * persisted with the reason and timestamp.
     */
    public function cancel(Invoice $invoice, string $reason, mixed $actor = null): Invoice;

    /**
     * Dispatch async PDF rendering for the invoice, returning a job/tracking
     * identifier (REQ-078-012, REQ-078-015).
     */
    public function render(Invoice $invoice): string;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForTenant(int $tenantId, int $invoiceId): ?Invoice;

    public function detailForTenant(int $tenantId, int $invoiceId): ?Invoice;

    /**
     * Platform-admin surface only — deliberately unscoped by tenant.
     */
    public function findGlobal(int $invoiceId): ?Invoice;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findOrderForBuyer(Invoice $invoice, int $orderId): ?Order;

    public function findForUser(int $userId, int $tenantId, int $invoiceId): ?Invoice;

    public function detailForUser(int $userId, int $tenantId, int $invoiceId): ?Invoice;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Vendor surface: invoices carrying at least one of this vendor's own
     * lines within the active tenant workspace, with `items` constrained to
     * that vendor's lines only (REQ-078-013).
     *
     * @param  array<string, mixed>  $filters
     */
    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Vendor surface: one invoice, same dual scope as listForVendor(). Null
     * when the invoice does not exist, belongs to another tenant, or carries
     * none of this vendor's lines — all three are indistinguishable by design
     * (anti-enumeration: the caller renders 404, never 403).
     */
    public function findForVendor(int $vendorId, int $tenantId, int $invoiceId): ?Invoice;

    /**
     * Current tenant's `InvoiceSetting` row, auto-created with column
     * defaults on first read if absent.
     */
    public function getOrCreateSettings(int $tenantId): InvoiceSetting;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSettings(int $tenantId, array $data, ?int $actorId = null): InvoiceSetting;

    /** @return array{numbering_reset:int, active_numbering_reset:int, active_numbering_policy_version:int, numbering_reset_effective_on:?string} */
    public function numberingSettings(InvoiceSetting $settings): array;
}
