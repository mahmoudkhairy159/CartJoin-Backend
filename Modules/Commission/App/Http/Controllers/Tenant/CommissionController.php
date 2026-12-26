<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Commission\App\Contracts\CommissionLedgerServiceInterface;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Commission\App\DTOs\CommissionLedgerScope;
use Modules\Commission\App\Http\Requests\Tenant\Commission\CaptureCommissionRequest;
use Modules\Commission\App\Http\Requests\Tenant\Commission\ListCommissionsRequest;
use Modules\Commission\App\Http\Requests\Tenant\Commission\PreviewCommissionRequest;
use Modules\Commission\App\Http\Resources\Tenant\Commission\OrderItemCommissionCollection;
use Modules\Commission\App\Http\Resources\Tenant\Commission\OrderItemCommissionResource;

class CommissionController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly CommissionLedgerServiceInterface $ledger,
        protected readonly CommissionServiceInterface $commissionService,
    ) {
        Auth::setDefaultDriver('tenant-api');
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:commission.show')->only(['index', 'show', 'preview']);
        $this->middleware('tenantPermission:commission.manage')->only(['capture']);
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function index(ListCommissionsRequest $request): JsonResponse
    {
        $paginator = $this->ledger->commissions(
            CommissionLedgerScope::tenant($this->resolvedTenantId()),
            $request->validated(),
        );

        return $this->successResponse(
            new OrderItemCommissionCollection($paginator),
            __('commission::app.commissions.list-retrieved'),
        );
    }

    public function show(int $commission): JsonResponse
    {
        $found = $this->ledger->find(CommissionLedgerScope::tenant($this->resolvedTenantId()), $commission);
        if (! $found) {
            abort(404, __('commission::app.commissions.not-found'));
        }

        return $this->successResponse(
            new OrderItemCommissionResource($found),
            __('commission::app.commissions.retrieved'),
        );
    }

    public function preview(PreviewCommissionRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $result = $this->commissionService->preview(
            $this->resolvedTenantId(),
            (int) $validated['vendor_id'],
            $validated,
        );

        return $this->successResponse($result, __('commission::app.commissions.preview'));
    }

    public function capture(CaptureCommissionRequest $request): JsonResponse
    {
        $this->resolvedTenantId();
        $captured = $this->commissionService->captureForOrder($request->orderId());

        return $this->successResponse(
            ['captured_count' => count($captured)],
            __('commission::app.commissions.capture-started'),
        );
    }
}
