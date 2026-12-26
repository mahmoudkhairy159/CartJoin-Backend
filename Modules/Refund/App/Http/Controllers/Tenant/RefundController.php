<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Support\PerPage;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Modules\Cart\App\Exceptions\FeatureUnavailableException;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Refund\App\Contracts\RefundDetailReadInterface;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Http\Requests\Tenant\ListRefundsRequest;
use Modules\Refund\App\Http\Requests\Tenant\Refund\PreviewRefundRequest;
use Modules\Refund\App\Http\Requests\Tenant\Refund\SettleRefundRequest;
use Modules\Refund\App\Http\Requests\Tenant\Refund\StoreRefundRequest;
use Modules\Refund\App\Http\Requests\Tenant\Refund\VerifyRefundRequest;
use Modules\Refund\App\Http\Requests\Tenant\Refund\WithdrawRefundRequest;
use Modules\Refund\App\Http\Resources\Tenant\Refund\RefundCollection;
use Modules\Refund\App\Http\Resources\Tenant\Refund\RefundPreviewResource;
use Modules\Refund\App\Http\Resources\Tenant\Refund\RefundResource;
use Throwable;

class RefundController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly RefundServiceInterface $refundService,
        protected readonly OrderServiceInterface $orderService,
        private readonly RefundDetailReadInterface $details,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:refunds.show')->only(['index', 'show', 'preview']);
        $this->middleware('tenantPermission:refunds.create')->only(['store']);
        $this->middleware('tenantPermission:refunds.settle')->only(['settle', 'verify']);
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

    public function index(ListRefundsRequest $request): JsonResponse
    {
        $paginator = $this->refundService->list(
            $this->resolvedTenantId(),
            $request->filters(),
            PerPage::cap($request->validated('per_page')),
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
            new RefundResource($this->details->tenantDetail($found)),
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
            RefundResource::collection($this->details->createdForOrder($order, $refunds)),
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

        $actor = Auth::guard('tenant-api')->user();

        // BE-4 four-eyes: the initiator of the refund cannot confirm their
        // own settlement unless they explicitly hold refunds.self-settle.
        if ($this->isInitiator($found, $actor) && ! $actor->hasPermission('refunds.self-settle')) {
            return $this->errorResponse(
                ['settlement_reference' => [__('refund::app.refunds.self-settle-forbidden')]],
                __('refund::app.refunds.self-settle-forbidden'),
                403,
            );
        }

        // Stored before the transaction (payment-proof pattern): an orphaned
        // object is removed if the DB write fails below.
        $proofPath = null;
        $proofFile = $request->proofFile();
        if ($proofFile !== null) {
            $proofPath = $proofFile->store('refund-settlement-proofs', (string) config('refund.proof_disk', 'local'));
            if (! is_string($proofPath)) {
                return $this->errorResponse(
                    ['proof' => [__('refund::app.refunds.proof-storage-failed')]],
                    __('refund::app.refunds.proof-storage-failed'),
                    500,
                );
            }
        }

        try {
            $settled = $this->refundService->settle(
                $found,
                $actor,
                $request->input('comment'),
                (string) $request->input('settlement_reference'),
                $proofPath,
            );
        } catch (Throwable $e) {
            if ($proofPath !== null) {
                Storage::disk((string) config('refund.proof_disk', 'local'))->delete($proofPath);
            }

            throw $e;
        }

        return $this->successResponse(
            new RefundResource($this->details->tenantDetail($settled)),
            __('refund::app.refunds.settled'),
        );
    }

    /**
     * BE-4: run a gateway refund inquiry for a stuck PENDING online leg and
     * settle or verify it when the provider answer is definitive. Unknown
     * leaves the refund untouched.
     */
    public function verify(VerifyRefundRequest $request, int $refund): JsonResponse
    {
        $found = $this->refundService->findForTenant($this->resolvedTenantId(), $refund);

        if (! $found) {
            abort(404, __('refund::app.errors.not-found'));
        }

        $verified = $this->refundService->verifyRefundWithGateway(
            $found,
            Auth::guard('tenant-api')->user(),
        );

        return $this->successResponse(
            new RefundResource($this->details->tenantDetail($verified)),
            __('refund::app.refunds.verified'),
        );
    }

    private function isInitiator(object $refund, object $actor): bool
    {
        return (int) $refund->initiated_by_id > 0
            && (string) $refund->initiated_by_type === $actor->getMorphClass()
            && (int) $refund->initiated_by_id === (int) $actor->getKey();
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
            new RefundResource($this->details->tenantDetail($withdrawn)),
            __('refund::app.refunds.withdrawn'),
        );
    }
}
