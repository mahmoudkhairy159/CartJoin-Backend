<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\OrderReturn\App\Contracts\ReturnDetailReadInterface;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Http\Requests\User\OrderReturn\ListMyReturnsRequest;
use Modules\OrderReturn\App\Http\Requests\User\OrderReturn\PreviewReturnRequest;
use Modules\OrderReturn\App\Http\Requests\User\OrderReturn\StoreReturnRequest;
use Modules\OrderReturn\App\Http\Requests\User\OrderReturn\StoreReturnShipmentRequest;
use Modules\OrderReturn\App\Http\Resources\Tenant\OrderReturn\ReturnShipmentResource;
use Modules\OrderReturn\App\Http\Resources\User\OrderReturn\ReturnEligibilityResource;
use Modules\OrderReturn\App\Http\Resources\User\OrderReturn\ReturnPreviewResource;
use Modules\OrderReturn\App\Http\Resources\User\OrderReturn\ReturnRequestCollection;
use Modules\OrderReturn\App\Http\Resources\User\OrderReturn\ReturnRequestResource;

/**
 * The customer's own returns.
 *
 * Every write is gated twice: the order must be the caller's own (resolved
 * through OrderServiceInterface::findOneForUser), and the return must be the
 * caller's own (findForUser). Both resolve by (user_id, tenant_id), so a
 * cross-tenant or cross-customer id is a 404, never a 403 — a 403 would
 * confirm the row exists.
 */
class OrderReturnController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly ReturnServiceInterface $returnService,
        private readonly ReturnDetailReadInterface $details,
        protected readonly OrderServiceInterface $orderService,
    ) {
        Auth::setDefaultDriver('user-api');
        $this->middleware('auth:user-api');
    }

    /**
     * Tenant comes from the authenticated customer's claim — never from an
     * unvalidated X-Tenant-ID header on the user surface.
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    protected function resolvedUserId(): int
    {
        return (int) Auth::guard('user-api')->id();
    }

    /**
     * Whole-order eligibility verdict, per-line reason codes (REQ-053-001).
     */
    public function eligibility(int $order): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();
        $orderModel = $this->orderService->findOneForUser($this->resolvedUserId(), $tenantId, $order);

        $eligibility = $this->returnService->checkEligibility($orderModel, [], $tenantId);

        return $this->successResponse(
            new ReturnEligibilityResource($eligibility),
            __('orderreturn::app.returns.eligibility-retrieved'),
        );
    }

    /**
     * Eligibility + the refund that would result. No writes (REQ-053-007).
     */
    public function preview(PreviewReturnRequest $request, int $order): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();
        $orderModel = $this->orderService->findOneForUser($this->resolvedUserId(), $tenantId, $order);

        $preview = $this->returnService->preview(
            $orderModel,
            $request->input('lines', []) ?? [],
            $tenantId,
            ReturnRefundMethod::tryFrom((int) $request->input('refund_method')),
        );

        return $this->successResponse(
            new ReturnPreviewResource($preview),
            __('orderreturn::app.returns.preview-generated'),
        );
    }

    public function store(StoreReturnRequest $request, int $order): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();
        $userId = $this->resolvedUserId();
        $orderModel = $this->orderService->findOneForUser($userId, $tenantId, $order);

        // An ineligible request raises ReturnIneligibleException, which
        // renders itself as a 422 carrying the per-line verdict.
        $return = $this->returnService->create(
            $orderModel,
            $request->input('lines'),
            $userId,
            $tenantId,
            $request->input('reason'),
            $request->input('notes'),
            ReturnRefundMethod::tryFrom((int) $request->input('refund_method')),
        );

        return $this->successResponse(
            new ReturnRequestResource($this->details->customerCreation($return, $userId)),
            __('orderreturn::app.returns.created'),
            201,
        );
    }

    public function index(ListMyReturnsRequest $request): JsonResponse
    {
        $paginator = $this->returnService->listForUser(
            $this->resolvedUserId(),
            $this->resolvedTenantId(),
            $request->safe()->except(['page', 'per_page']),
            (int) ($request->validated('per_page') ?? 15),
        );

        return $this->successResponse(
            new ReturnRequestCollection($paginator),
            __('orderreturn::app.returns.list-retrieved'),
        );
    }

    public function show(int $return): JsonResponse
    {
        $found = $this->findOwnOr404($return);

        return $this->successResponse(
            new ReturnRequestResource($this->details->customerDetail($found, $this->resolvedUserId())),
            __('orderreturn::app.returns.retrieved'),
        );
    }

    /**
     * Reverse-logistics tracking (REQ-053-012). The service rejects anything
     * that is not `approved` with a 422.
     */
    public function attachShipment(StoreReturnShipmentRequest $request, int $return): JsonResponse
    {
        $found = $this->findOwnOr404($return);

        $shipment = $this->returnService->attachShipment($found, $request->validated());

        return $this->successResponse(
            new ReturnShipmentResource($shipment),
            __('orderreturn::app.returns.shipment-attached'),
            201,
        );
    }

    protected function findOwnOr404(int $returnId)
    {
        $found = $this->returnService->findForUser(
            $this->resolvedUserId(),
            $this->resolvedTenantId(),
            $returnId,
        );

        if (! $found) {
            abort(404, __('orderreturn::app.errors.not-found'));
        }

        return $found;
    }
}
