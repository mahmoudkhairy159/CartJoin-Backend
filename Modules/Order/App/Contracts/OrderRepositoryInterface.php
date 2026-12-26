<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderNote;
use Modules\Order\App\Models\OrderStatusHistory;
use Modules\TenantAdmin\App\Models\TenantAdmin;

interface OrderRepositoryInterface extends CrudRepositoryInterface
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

    public function staffMember(int $tenantId, int $actorId): ?TenantAdmin;

    public function activeStaff(Order $order, int $actorId): TenantAdmin;

    public function buyerOwnsInvoice(Order $order, int $buyerId): bool;

    public function pendingOrderCoupons(Order $order): Collection;

    public function lockedReservations(Order $order, ?int $confirmedVariantId = null): Collection;

    public function refreshLocked(Order $order): void;

    public function transition(Order $order, OrderStatus $status): void;

    public function recordTransition(Order $order, array $attributes): OrderStatusHistory;

    public function recordNote(Order $order, array $attributes): OrderNote;

    public function scheduleCancellationRefund(Order $order, ?string $lateCapture = null): void;

    public function flagSettlementReview(Order $order): void;

    public function recordWalletFailure(Order $order, string $error, int $attempts, ?DateTimeInterface $retryAt): void;

    public function recordGiftCardFailure(Order $order, string $error, int $attempts, ?DateTimeInterface $retryAt): void;

    public function retryWallet(Order $order): void;

    public function retryGiftCard(Order $order): void;

    public function completeSettlement(Order $order, PaymentStatus $paymentStatus): void;

    public function markPaymentFailed(Order $order, bool $cancel): void;

    public function markTendersCommitted(Order $order): void;
}
