<?php

declare(strict_types=1);

namespace Modules\Refund\App\Contracts;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Modules\Refund\App\Models\Refund;

interface RefundRepositoryInterface extends RefundDetailRepositoryInterface
{
    public function standaloneRefundLegs(int $tenantId, int $orderId, int $refundId): EloquentCollection;

    public function hasUnattributedStandaloneRefund(int $tenantId, int $orderId, array $lineIds): bool;

    public function findDispatchedTestRefund(int $tenantId, int $paymentId, int $refundId, int $buyerId): ?Refund;

    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findById(int $id, int $tenantId): ?Refund;

    public function findGlobal(int $id): ?Refund;

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function create(array $data): Refund;

    public function update(array $data, int $id): Refund;

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForVendor(int $vendorId, int $tenantId, int $refundId): ?Refund;

    public function loadVendorItems(Refund $refund, int $vendorId, int $tenantId): Refund;

    public function loadVendorItemsForCollection(EloquentCollection $refunds, int $vendorId, int $tenantId): EloquentCollection;

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForUser(int $userId, int $tenantId, int $refundId): ?Refund;

    public function reservedHeadroom(int $tenantId, int $paymentId): string;

    public function hasHeadroomReservingForOrder(int $tenantId, int $orderId): bool;

    public function reservedForOrder(int $tenantId, int $orderId): string;

    public function settledTotalForOrder(int $tenantId, int $orderId): string;

    public function agedDispatchesNeedingReview(int $tenantId, DateTimeInterface $cutoff): EloquentCollection;

    public function findPendingByPayment(int $tenantId, int $paymentId, string $providerRefundId): ?Refund;

    public function findLateSuccessCandidateByPayment(int $tenantId, int $paymentId, string $providerRefundId): ?Refund;
}
