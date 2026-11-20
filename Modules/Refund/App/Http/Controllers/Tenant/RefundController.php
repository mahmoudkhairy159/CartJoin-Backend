<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Support\PerPage;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Cart\App\Exceptions\FeatureUnavailableException;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Http\Requests\Tenant\Refund\PreviewRefundRequest;
use Modules\Refund\App\Http\Requests\Tenant\Refund\SettleRefundRequest;
use Modules\Refund\App\Http\Requests\Tenant\Refund\StoreRefundRequest;
use Modules\Refund\App\Http\Requests\Tenant\Refund\WithdrawRefundRequest;
use Modules\Refund\App\Http\Resources\Tenant\Refund\RefundCollection;
use Modules\Refund\App\Http\Resources\Tenant\Refund\RefundPreviewResource;
use Modules\Refund\App\Http\Resources\Tenant\Refund\RefundResource;

class RefundController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly RefundServiceInterface $refundService,
        protected readonly OrderServiceInterface $orderService,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:refunds.show')->only(['index', 'show', 'preview']);
        $this->middleware('tenantPermission:refunds.create')->only(['store']);
        $this->middleware('tenantPermission:refunds.settle')->only(['settle']);
        $this->middleware('tenantPermission:refunds.withdraw')->only(['withdraw']);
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
        $paginator = $this->refundService->list(
            $this->resolvedTenantId(),
            $request->query(),
            PerPage::cap($request->get('per_page')),
        );

        return $this->successResponse(
            new RefundCollection($paginator),
            __('refund::app.refunds.list-retrieved'),
        );
    }

    public function show(int $refund): JsonResponse
    {
        $found = $this->refundService->findForTenant($this->resolvedTenantId(), $refund);

        if (! $found) {
            abort(404, __('refund::app.errors.not-found'));
        }

        return $this->successResponse(
            new RefundResource($found->load(['items.orderItem', 'statusHistory'])),
            __('refund::app.refunds.retrieved'),
        );
    }

    public function preview(PreviewRefundRequest $request, int $order): JsonResponse
    {
        $orderModel = $this->orderService->findOneForTenant($this->resolvedTenantId(), $order);

        $preview = $this->refundService->preview(
            $orderModel,
            $request->input('lines'),
            (string) $request->input('amount'),
            (string) $request->input('method', 'gateway'),
        );

        return $this->successResponse(
            new RefundPreviewResource($preview),
            __('refund::app.refunds.preview-generated'),
        );
    }

    public function store(StoreRefundRequest $request, int $order): JsonResponse
    {
        $orderModel = $this->orderService->findOneForTenant($this->resolvedTenantId(), $order);
        $actor = Auth::guard('tenant-api')->user();

        try {
            $refunds = $this->refundService->initiate(
                $orderModel,
                $request->input('lines'),
                (string) $request->input('amount'),
                $actor,
                (string) $request->input('method', 'gateway'),
                $request->input('reason'),
                $request->input('idempotency_key'),
            );
        } catch (FeatureUnavailableException $e) {
            return $this->errorResponse(
                ['method' => $e->getMessage()],
                __('refund::app.refunds.feature-unavailable'),
                503,
            );
        }

        return $this->successResponse(
            RefundResource::collection(collect($refunds)->each->load('items')),
            __('refund::app.refunds.created'),
            201,
        );
    }

    public function settle(SettleRefundRequest $request, int $refund): JsonResponse
    {
        $found = $this->refundService->findForTenant($this->resolvedTenantId(), $refund);

        if (! $found) {
            abort(404, __('refund::app.errors.not-found'));
        }

        $settled = $this->refundService->settle(
            $found,
            Auth::guard('tenant-api')->user(),
            $request->input('comment'),
        );

        return $this->successResponse(
            new RefundResource($settled->load(['items.orderItem', 'statusHistory'])),
            __('refund::app.refunds.settled'),
        );
    }

    public function withdraw(WithdrawRefundRequest $request, int $refund): JsonResponse
    {
        $found = $this->refundService->findForTenant($this->resolvedTenantId(), $refund);

        if (! $found) {
            abort(404, __('refund::app.errors.not-found'));
        }

        $withdrawn = $this->refundService->withdraw(
            $found,
            Auth::guard('tenant-api')->user(),
            $request->input('reason'),
        );

        return $this->successResponse(
            new RefundResource($withdrawn->load(['items.orderItem', 'statusHistory'])),
            __('refund::app.refunds.withdrawn'),
        );
    }
}
