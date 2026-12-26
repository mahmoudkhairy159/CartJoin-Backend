<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Exceptions\InvalidOrderStatusTransitionException;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderNote;
use Modules\TenantAdmin\App\Models\TenantAdmin;

interface OrderServiceInterface extends BaseServiceInterface
{
    /**
     * Transition an order to a new status per the documented state machine.
     *
     * @param  OrderStatus  $to  Target status.
     * @param  mixed  $actor  The authenticated actor performing the transition (polymorphic).
     * @param  string|null  $comment  Optional comment for the status history row.
     *
     * @throws InvalidOrderStatusTransitionException
     */
    public function updateStatus(Order $order, OrderStatus $to, mixed $actor, ?string $comment = null): Order;

    public function mayCancel(Order $order, mixed $actor): bool;

    /** @param Collection<int, Order> $orders
     * @return array<int, bool>
     */
    public function cancellationFlags(Collection $orders, mixed $actor): array;

    public function prepareForDispatch(int $tenantId, int $orderId): void;

    public function listForAdmin(array $filters, ?string $sortBy, string $sortDirection, int $perPage): LengthAwarePaginator;

    /** List orders scoped to a tenant. */
    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /** Find a single order scoped to a tenant (throws if not found or wrong tenant). */
    public function findOneForTenant(int $tenantId, int $id): Order;

    /** Tenant show includes an invoice reference. Mutation reads omit this relation. */
    public function tenantDetail(int $tenantId, int $id): Order;

    public function findForConfirmation(int $id, ?int $tenantId): Order;

    /**
     * List orders for a vendor admin, with totals scoped to that vendor's lines.
     */
    public function listForVendor(int $tenantId, int $vendorId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Find a single order for a vendor admin, dual-scoped to
     * (tenant, vendor) and with `items` eager-loaded **constrained to that
     * vendor's own lines**.
     *
     * Ownership is decided by the immutable `order_items.vendor_id` snapshot
     * frozen at checkout, never by a live join to the mutable `products`
     * table. Throws `ModelNotFoundException` (→ 404, never 403) when the
     * order does not exist, belongs to another tenant, or contains no line
     * owned by this vendor.
     *
     * @throws ModelNotFoundException
     */
    public function findOneForVendor(int $tenantId, int $vendorId, int $id): Order;

    /** List orders scoped to a user within a tenant. */
    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /** Find a single order owned by the user within the tenant. */
    public function findOneForUser(int $userId, int $tenantId, int $id): Order;

    /** Add an internal/external note to an order. */
    public function addNote(Order $order, string $body, bool $isInternal, mixed $actor): OrderNote;

    /**
     * Webhook-driven stub: confirm an order after successful payment.
     * Wires inventory confirmation + status transition.
     * Implemented as a stub for 051-payment to call later.
     */
    public function confirmOrder(Order $order, bool $fromRecovery = false): Order;

    public function retryGiftCardSettlement(int $tenantId, int $orderId, int $expectedAttempts, string $reason, TenantAdmin $actor): Order;

    public function retryWalletSettlement(int $tenantId, int $orderId, int $expectedAttempts, string $reason, TenantAdmin $actor): Order;

    public function recordLateCancellationCapture(Order $order, string $capturedExternalAmount): void;

    /**
     * Webhook-driven stub: fail an order after payment failure.
     * Wires inventory release + status transition.
     * Implemented as a stub for 051-payment to call later.
     */
    public function failOrder(Order $order, string $reason = ''): Order;

    /**
     * BE-3: release an order's stock, wallet, gift-card, loyalty, coupon and
     * flash-sale holds through the same release paths cancellation uses,
     * WITHOUT cancelling the order or firing OrderCancelled. Used by the
     * payment expiry sweeper when a hosted attempt lapses: the invoice stays
     * payable, so the order remains open while nothing stays locked behind
     * it. All releases are idempotent.
     */
    public function releasePaymentHolds(Order $order, string $reason): Order;

    /**
     * Export orders matching the given filters.
     * Dispatches a queued job on the 'exports' queue and returns the job ID.
     *
     * The worker uses a fixed chunk size. The parameter is retained for
     * callers of the shared base service contract.
     *
     * @param  array<string, mixed>  $filters
     * @return string The dispatched job's ID (for polling/tracking).
     */
    public function export(array $filters = [], int $chunkSize = 1000): string;
}
