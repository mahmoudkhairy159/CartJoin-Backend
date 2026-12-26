<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\OrderReturn\App\Models\ReturnRequest;

interface ReturnRequestRepositoryInterface extends ReturnDetailRepositoryInterface
{
    public function create(array $data): ReturnRequest;

    public function update(array $data, int $id): ReturnRequest;

    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findById(int $id, int $tenantId): ?ReturnRequest;

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForUser(int $userId, int $tenantId, int $id): ?ReturnRequest;

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForVendor(int $vendorId, int $tenantId, int $id): ?ReturnRequest;

    public function loadVendorItems(ReturnRequest $return, int $vendorId, int $tenantId): ReturnRequest;

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findGlobal(int $id): ?ReturnRequest;

    public function countForTenantMonth(int $tenantId, string $yearMonth): int;

    public function orderHasUnsettledRefund(ReturnRequest $return): bool;

    public function returnedQuantityForOrderItem(int $tenantId, int $orderItemId, ?int $excludeReturnId = null): int;

    public function hasOpenReturnForLines(int $tenantId, int $orderId, array $lineIds): bool;

    public function reconciledRefundExists(int $tenantId, int $orderId, int $commandId): bool;
}
