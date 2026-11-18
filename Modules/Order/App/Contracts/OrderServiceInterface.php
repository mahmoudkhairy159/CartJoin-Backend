<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Exceptions\InvalidOrderStatusTransitionException;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderNote;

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

    public function prepareForDispatch(int $tenantId, int $orderId): void;

    /** List orders scoped to a tenant. */
    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /** Find a single order scoped to a tenant (throws if not found or wrong tenant). */
    public function findOneForTenant(int $tenantId, int $id): Order;

    /**
     * List orders for a vendor admin, dual-scoped to (tenant, vendor), with
     * `items` eager-loaded constrained to that vendor's own lines.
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
    public function confirmOrder(Order $order): Order;

    /**
     * Webhook-driven stub: fail an order after payment failure.
     * Wires inventory release + status transition.
     * Implemented as a stub for 051-payment to call later.
     */
    public function failOrder(Order $order, string $reason = ''): Order;

    /**
     * Export orders matching the given filters.
     * Dispatches a queued job on the 'exports' queue and returns the job ID.
     *
     * `$chunkSize` is required by BaseServiceInterface::export() and must stay
     * in the signature even though this implementation does not read it yet —
     * omitting it makes the whole application fail to boot. It will be handed
     * to the queued job once the real export infrastructure lands.
     *
     * @param  array<string, mixed>  $filters
     * @return string The dispatched job's ID (for polling/tracking).
     */
    public function export(array $filters = [], int $chunkSize = 1000): string;
}
