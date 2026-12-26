<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Models\Order;

interface InvoiceRepositoryInterface
{
    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findById(int $id, int $tenantId): ?Invoice;

    public function detailForTenant(int $tenantId, int $invoiceId): ?Invoice;

    public function findGlobal(int $id): ?Invoice;

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function create(array $data): Invoice;

    public function findIssuedCheckout(int $tenantId, int $userId, string $idempotencyKey): ?Invoice;

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findOrderForBuyer(Invoice $invoice, int $orderId): ?Order;

    public function findForUser(int $userId, int $tenantId, int $invoiceId): ?Invoice;

    public function detailForUser(int $userId, int $tenantId, int $invoiceId): ?Invoice;

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForVendor(int $vendorId, int $tenantId, int $invoiceId): ?Invoice;
}
