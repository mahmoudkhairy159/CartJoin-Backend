<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Cart\App\Exceptions\FeatureUnavailableException;
use Modules\OrderReturn\App\Contracts\ReturnPolicyServiceInterface;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn\ApproveReturnRequest;
use Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn\CancelReturnRequest;
use Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn\CloseMissingReturnShipmentRequest;
use Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn\ExchangeReturnRequest;
use Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn\MarkReceivedRequest;
use Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn\ReconcileReturnRefundRequest;
use Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn\RefundReturnRequest;
use Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn\RejectReturnRequest;
use Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn\RestockReturnRequest;
use Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn\UpdateReturnRequest;
use Modules\OrderReturn\App\Http\Resources\Tenant\OrderReturn\ReturnRequestCollection;
use Modules\OrderReturn\App\Http\Resources\Tenant\OrderReturn\ReturnRequestResource;
use Modules\OrderReturn\App\Repositories\ReturnRequestRepository;

/**
 * The tenant admin holds the only authority that moves a return
 * (REQ-053-002). A vendor's inspection is advice; this surface decides.
 */
class OrderReturnController extends Controller
{
    use ApiResponseTrait;

    /**
     * The repository is injected only for the notes-only update — the one
     * write on this surface that is not a state transition and therefore
     * has no business going through ReturnService.
     */
    public function __construct(
        protected readonly ReturnServiceInterface $returnService,
        protected readonly ReturnPolicyServiceInterface $policyService,
        protected readonly ReturnRequestRepository $returnRequestRepository,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:returns.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:returns.update')->only(['update']);
        $this->middleware('tenantPermission:returns.approve')->only(['approve']);
        $this->middleware('tenantPermission:returns.reject')->only(['reject']);
        $this->middleware('tenantPermission:returns.cancel')->only(['cancel']);
        $this->middleware('tenantPermission:returns.mark_received')->only(['markReceived', 'closeMissingShipment']);
        $this->middleware('tenantPermission:returns.restock')->only(['restock']);
        $this->middleware('tenantPermission:returns.refund')->only(['refund', 'reconcileRefund']);
        $this->middleware('tenantPermission:refunds.show')->only(['reconcileRefund']);
        $this->middleware('tenantPermission:returns.exchange')->only(['exchange']);
        $this->middleware('tenantPermission:return_policy.manage')->only(['policy']);
    }

    /**
     * Tenant identity comes from the authenticated claim only — never from a
     * client-supplied X-Tenant-ID (constitution: tenant isolation).
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->returnService->listForTenant(
            $this->resolvedTenantId(),
            $request->query(),
            (int) $request->get('per_page', 15),
        );

        return $this->successResponse(
            new ReturnRequestCollection($paginator),
            __('orderreturn::app.returns.list-retrieved'),
        );
    }

    public function show(int $return): JsonResponse
    {
        $found = $this->findOr404($return);

        return $this->successResponse(
            new ReturnRequestResource($found->load(['items.orderItem', 'shipments', 'receipts', 'statusHistory'])),
            __('orderreturn::app.returns.retrieved'),
        );
    }

    /**
     * Internal notes only. `status` is rejected by the FormRequest — the
     * lifecycle moves through the action endpoints below, never through a
     * generic PUT.
     */
    public function update(UpdateReturnRequest $request, int $return): JsonResponse
    {
        $found = $this->findOr404($return);

        $updated = $this->returnRequestRepository->update(
            ['notes' => $request->input('notes')],
            (int) $found->id,
        );

        return $this->successResponse(
            new ReturnRequestResource($updated->load(['items.orderItem', 'shipments', 'statusHistory'])),
            __('orderreturn::app.returns.updated'),
        );
    }

    public function approve(ApproveReturnRequest $request, int $return): JsonResponse
    {
        $found = $this->findOr404($return);

        $approved = $this->returnService->approve(
            $found,
            Auth::guard('tenant-api')->user(),
            $request->input('comment'),
        );

        return $this->successResponse(
            new ReturnRequestResource($approved->load(['items.orderItem', 'shipments', 'statusHistory'])),
            __('orderreturn::app.returns.approved'),
        );
    }

    public function reject(RejectReturnRequest $request, int $return): JsonResponse
    {
        $found = $this->findOr404($return);

        $rejected = $this->returnService->reject(
            $found,
            Auth::guard('tenant-api')->user(),
            (string) $request->input('reason'),
        );

        return $this->successResponse(
            new ReturnRequestResource($rejected->load(['items.orderItem', 'shipments', 'statusHistory'])),
            __('orderreturn::app.returns.rejected'),
        );
    }

    /**
     * Records the inspection result per line and moves approved → received.
     */
    public function markReceived(MarkReceivedRequest $request, int $return): JsonResponse
    {
        $found = $this->findOr404($return);
        $data = $request->validated();

        $received = $this->returnService->markReceived(
            $found,
            $data['items'],
            Auth::guard('tenant-api')->user(),
            isset($data['shipment_id']) ? (int) $data['shipment_id'] : null,
            $data['request_id'] ?? null,
            $request->boolean('finalize', true),
        );

        return $this->successResponse(
            new ReturnRequestResource($received->load(['items.orderItem', 'shipments', 'receipts', 'statusHistory'])),
            __($received->hasOpenIntake() ? 'orderreturn::app.returns.partial-received' : (
                $received->hasFinalReceipt() ? 'orderreturn::app.returns.received' : 'orderreturn::app.returns.closed-empty'
            )),
        );
    }

    public function cancel(CancelReturnRequest $request, int $return): JsonResponse
    {
        $cancelled = $this->returnService->cancel(
            $this->findOr404($return),
            Auth::guard('tenant-api')->user(),
            $request->validated('reason'),
        );

        return $this->successResponse(
            new ReturnRequestResource($cancelled->load(['items.orderItem', 'shipments', 'statusHistory'])),
            __('orderreturn::app.returns.cancelled'),
        );
    }

    public function closeMissingShipment(CloseMissingReturnShipmentRequest $request, int $return, int $shipment): JsonResponse
    {
        $updated = $this->returnService->closeMissingShipment(
            $this->findOr404($return),
            $shipment,
            Auth::guard('tenant-api')->user(),
            $request->validated('reason'),
        );

        return $this->successResponse(
            new ReturnRequestResource($updated->load(['items.orderItem', 'shipments', 'receipts', 'statusHistory'])),
            __('orderreturn::app.returns.parcel-closed-missing'),
        );
    }

    /**
     * Restocks qualifying lines through Inventory. Idempotent: lines already
     * credited are skipped, and a repeat call on an already-restocked return
     * is a no-op rather than an invalid transition.
     */
    public function restock(RestockReturnRequest $request, int $return): JsonResponse
    {
        $found = $this->findOr404($return);

        $restocked = $this->returnService->restock($found, Auth::guard('tenant-api')->user(), $request->validated('locations', []));

        return $this->successResponse(
            new ReturnRequestResource($restocked->load(['items.orderItem', 'shipments', 'statusHistory'])),
            __('orderreturn::app.returns.restocked'),
        );
    }

    /**
     * Delegates to Refund (052). No amount is accepted or computed here.
     *
     * A store-credit request maps to Refund's `wallet` method, which is
     * unbuilt today and throws FeatureUnavailableException — surfaced as a
     * clean 503 rather than a silent fallback to the customer's card.
     */
    public function refund(RefundReturnRequest $request, int $return): JsonResponse
    {
        $found = $this->findOr404($return);

        try {
            $refunded = $this->returnService->issueRefund(
                $found,
                ReturnRefundMethod::from((int) $request->input('method')),
                Auth::guard('tenant-api')->user(),
            );
        } catch (FeatureUnavailableException $e) {
            return $this->errorResponse(
                ['method' => $e->getMessage()],
                __('orderreturn::app.returns.feature-unavailable'),
                503,
            );
        }

        return $this->successResponse(
            new ReturnRequestResource($refunded->load(['items.orderItem', 'shipments', 'statusHistory'])),
            __('orderreturn::app.returns.refunded'),
        );
    }

    public function reconcileRefund(ReconcileReturnRefundRequest $request, int $return): JsonResponse
    {
        $data = $request->validated();
        $updated = $this->returnService->reconcileStandaloneRefund(
            $this->findOr404($return),
            (int) $data['refund_id'],
            Auth::guard('tenant-api')->user(),
            $data['reason'],
        );

        return $this->successResponse(new ReturnRequestResource($updated->load(['items.orderItem', 'shipments', 'statusHistory'])));
    }

    public function exchange(ExchangeReturnRequest $request, int $return): JsonResponse
    {
        $exchanged = $this->returnService->exchange(
            $this->findOr404($return),
            Auth::guard('tenant-api')->user(),
            (string) $request->validated('reason'),
        );

        return $this->successResponse(
            new ReturnRequestResource($exchanged->load(['items.orderItem', 'shipments', 'statusHistory', 'exchangeOrder'])),
            __('orderreturn::app.returns.exchanged'),
        );
    }

    /**
     * The active return window (REQ-053-006). Read-only today: the value is
     * module config, and becomes a per-tenant Settings (032) lookup behind
     * this same endpoint without a contract change.
     */
    public function policy(): JsonResponse
    {
        return $this->successResponse(
            ['return_window_days' => $this->policyService->getReturnWindowDays($this->resolvedTenantId())],
            __('orderreturn::app.returns.policy-retrieved'),
        );
    }

    protected function findOr404(int $returnId)
    {
        $found = $this->returnService->findForTenant($this->resolvedTenantId(), $returnId);

        if (! $found) {
            abort(404, __('orderreturn::app.errors.not-found'));
        }

        return $found;
    }
}
