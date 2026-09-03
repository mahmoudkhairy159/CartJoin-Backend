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
     * Transcribe an order's frozen totals into a new, immutable, gaplessly
     * numbered invoice (REQ-078-001..004). Never recomputes order totals.
     * Idempotent per (tenant_id, invoiceable) — a second call for the same
     * order returns the already-issued invoice instead of creating a
     * duplicate.
     */
    public function issueForOrder(Order $order): Invoice;

    /**
     * Cancel a draft/issued invoice. Throws a domain exception once the
     * invoice has reached `paid` or later (REQ-078-007).
     */
    public function cancel(Invoice $invoice, string $reason): Invoice;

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

    /**
     * Platform-admin surface only — deliberately unscoped by tenant.
     */
    public function findGlobal(int $invoiceId): ?Invoice;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForUser(int $userId, int $tenantId, int $invoiceId): ?Invoice;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Current tenant's `InvoiceSetting` row, auto-created with column
     * defaults on first read if absent.
     */
    public function getOrCreateSettings(int $tenantId): InvoiceSetting;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSettings(int $tenantId, array $data): InvoiceSetting;
}
