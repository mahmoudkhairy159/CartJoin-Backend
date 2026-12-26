<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Order\App\Models\Order;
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

    public function claimedUnits(int $tenantId, int $orderId, array $orderItemIds): array;

    public function hasOpenReturnForLines(int $tenantId, int $orderId, array $lineIds): bool;

    public function reconciledRefundExists(int $tenantId, int $orderId, int $commandId): bool;

    public function tenantCode(int $tenantId): string;

    public function numberTaken(int $tenantId, string $number): bool;

    public function lockForOrder(Order $order, int $returnId): ReturnRequest;

    public function forReconciliation(int $tenantId, int $returnId): ReturnRequest;

    public function withItems(ReturnRequest $return): ReturnRequest;

    public function withExchange(ReturnRequest $return): ReturnRequest;

    public function recordHistory(ReturnRequest $return, array $attributes): void;

    public function hasReceivedItems(ReturnRequest $return): bool;

    public function hasRefunds(ReturnRequest $return): bool;

    public function refundStatuses(ReturnRequest $return): Collection;

    public function canRecoverRefund(int $tenantId, int $orderId, int $returnId): bool;

    public function requestRefundRecheck(int $tenantId, int $orderId, int $returnId): void;
}
