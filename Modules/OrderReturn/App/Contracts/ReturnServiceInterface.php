<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Order\App\Models\Order;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Exceptions\InvalidReturnStatusTransitionException;
use Modules\OrderReturn\App\Exceptions\ReturnIneligibleException;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\OrderReturn\App\Models\ReturnShipment;
use Modules\TenantAdmin\App\Models\TenantAdmin;

interface ReturnServiceInterface
{
    /**
     * Evaluate an order + requested lines against the return policy
     * (REQ-053-001). The read-only eligibility endpoint and the create path
     * share the same verdict for orders within the tenant.
     *
     * @param  list<array{order_item_id:int, quantity?:int}>  $lines  Empty means "every line of the order".
     * @return array{eligible:bool, delivered_at:?string, window_days:int, expires_at:?string, reasons:list<string>, lines:list<array{order_item_id:int, eligible:bool, reason:?string, returnable_quantity:int}>}
     *
     * @throws ModelNotFoundException If the order is outside the active tenant.
     */
    public function checkEligibility(Order $order, array $lines, int $tenantId): array;

    /**
     * Eligibility + the refund that would result, with no writes
     * (REQ-053-007). The money section is produced by Refund's own preview
     * and is omitted entirely when the request is ineligible.
     *
     * @param  list<array{order_item_id:int, quantity?:int}>  $lines
     * @return array{eligibility: array<string, mixed>, refund: array<string, mixed>|null}
     */
    public function preview(Order $order, array $lines, int $tenantId, ?ReturnRefundMethod $method = null): array;

    /**
     * @param  list<array{order_item_id:int, quantity:int}>  $lines
     *
     * @throws ReturnIneligibleException
     */
    public function create(Order $order, array $lines, int $userId, int $tenantId, ?string $reason = null, ?string $notes = null, ?ReturnRefundMethod $preference = null): ReturnRequest;

    /**
     * The one place ReturnRequest.status is ever written: takes a row lock,
     * validates the edge against ReturnStatus::transitions(), and writes a
     * return_status_history row (REQ-053-002).
     *
     * @throws InvalidReturnStatusTransitionException
     */
    public function transition(ReturnRequest $return, ReturnStatus $to, ?object $actor = null, ?string $comment = null): ReturnRequest;

    public function approve(ReturnRequest $return, object $actor, ?string $comment = null): ReturnRequest;

    public function reject(ReturnRequest $return, object $actor, string $reason): ReturnRequest;

    public function canCancelBeforeReceipt(ReturnRequest $return): bool;

    public function cancel(ReturnRequest $return, object $actor, string $reason): ReturnRequest;

    public function expire(ReturnRequest $return): void;

    /**
     * Record received quantity deltas. Finalize only once every parcel and required line is accounted for.
     *
     * @param  list<array{return_item_id:int, quantity_received:int, condition:int, restock?:bool}>  $inspectedLines
     */
    public function markReceived(ReturnRequest $return, array $inspectedLines, object $actor, ?int $shipmentId = null, ?string $requestId = null, bool $finalize = true): ReturnRequest;

    public function closeMissingShipment(ReturnRequest $return, int $shipmentId, TenantAdmin $actor, string $reason): ReturnRequest;

    /**
     * Vendor-scoped, advisory-only line inspection (REQ-053-003). Never
     * touches ReturnRequest.status.
     *
     * @param  list<array{return_item_id:int, condition?:int, restock?:bool, vendor_recommendation?:int, inspection_notes?:string}>  $lines
     */
    public function recordVendorInspection(ReturnRequest $return, int $vendorId, int $tenantId, array $lines): ReturnRequest;

    /**
     * Restock every qualifying line through Inventory (REQ-053-004).
     * Idempotent: already-restocked lines are skipped.
     */
    public function restock(ReturnRequest $return, object $actor, array $locations = []): ReturnRequest;

    /**
     * Trigger a refund for the inspected quantities (REQ-053-005).
     *
     * Takes no amount, by design: the figure comes from Refund's own
     * refundable-balance computation and is validated by Refund's headroom
     * check. There is no way for a caller to supply one.
     */
    public function issueRefund(ReturnRequest $return, ReturnRefundMethod $method, object $actor): ReturnRequest;

    public function reconcileStandaloneRefund(ReturnRequest $return, int $refundId, TenantAdmin $actor, string $reason): ReturnRequest;

    public function blocksStandaloneRefund(int $tenantId, int $orderId, array $lineIds): bool;

    public function reconcileRefund(int $tenantId, int $returnId): ReturnRequest;

    public function canRecoverRefund(int $tenantId, int $orderId, int $returnId): bool;

    public function requestRefundRecheck(int $tenantId, int $orderId, int $returnId): void;

    public function exchange(ReturnRequest $return, TenantAdmin $actor, string $reason): ReturnRequest;

    /**
     * @param  array{carrier?:string, tracking_number?:string, tracking_url?:string, shipped_at?:string}  $data
     */
    public function attachShipment(ReturnRequest $return, array $data): ReturnShipment;

    // ------------------------------------------------------------------
    // Surface-scoped reads — 404 (null) rather than 403 on a scope miss.
    // ------------------------------------------------------------------

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function updateNotes(ReturnRequest $return, ?string $notes): ReturnRequest;

    public function findForTenant(int $tenantId, int $returnId): ?ReturnRequest;

    public function listForUser(int $userId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForUser(int $userId, int $tenantId, int $returnId): ?ReturnRequest;

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findForVendor(int $vendorId, int $tenantId, int $returnId): ?ReturnRequest;

    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findGlobal(int $returnId): ?ReturnRequest;
}
