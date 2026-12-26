<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Order\App\Models\Order;

interface OrderRepositoryInterface
{
    public function listForAdmin(array $filters, ?string $sortBy, string $sortDirection, int $perPage): LengthAwarePaginator;

    public function listForTenant(int $tenantId, array $filters, int $perPage): LengthAwarePaginator;

    public function listForVendor(int $tenantId, int $vendorId, array $filters, int $perPage): LengthAwarePaginator;

    public function listForUser(int $userId, int $tenantId, array $filters, int $perPage): LengthAwarePaginator;

    public function findForConfirmation(int $id, ?int $tenantId): Order;

    public function lockedForMutation(int $tenantId, int $orderId): Order;

    public function findScoped(int $tenantId, int $orderId): Order;

    public function findForTenantStaff(int $tenantId, int $orderId, bool $withInvoice = false): Order;

    public function findForVendor(int $tenantId, int $vendorId, int $id): ?Order;

    public function findForUser(int $userId, int $tenantId, int $id): ?Order;

    public function loadMissingItems(Order $order): void;

    public function afterMutation(Order $order): Order;

    public function withTenantInvoiceId(Order $order): Order;

    /** @return list<int> */
    public function idsForInvoice(int $tenantId, int $invoiceId): array;
}
