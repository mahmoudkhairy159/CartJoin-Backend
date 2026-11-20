<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Commission\App\DTOs\CommissionAdjustmentData;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Http\Requests\Tenant\CommissionAdjustment\StoreCommissionAdjustmentRequest;
use Modules\Commission\App\Http\Resources\Tenant\CommissionAdjustment\CommissionAdjustmentCollection;
use Modules\Commission\App\Http\Resources\Tenant\CommissionAdjustment\CommissionAdjustmentResource;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Vendor\App\Models\TenantVendor;

class CommissionAdjustmentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly CommissionServiceInterface $commissionService,
    ) {
        Auth::setDefaultDriver('tenant-api');
        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:commission.show')->only(['index']);
        $this->middleware('tenantPermission:commission.adjust')->only(['store']);
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    /**
     * Correlated subquery resolving the `tenant_vendors` row id for the
     * adjustment's vendor, within the tenant this query already filters on.
     * The dashboard's vendor link targets `/tenant-vendors/{id}`, which takes
     * the association id, not the `vendors.id` the rows carry.
     *
     * It lives here rather than in CommissionAdjustmentRepository because this
     * read path queries the model directly and never touches the repository.
     *
     * A subquery rather than a join: a join risks row multiplication and an
     * `id` collision with the paginator. Deliberately not a relation either —
     * a `hasOne(TenantVendor, 'vendor_id', 'vendor_id')` carries no tenant
     * scope and would resolve an arbitrary tenant's row when lazy-loaded.
     *
     * Note the mandatory `select('commission_adjustments.*')`: `addSelect()`
     * on a query whose `columns` is still null makes the subquery the *only*
     * selected column, silently emptying the payload.
     */
    private static function tenantVendorIdSubquery(int $tenantId): EloquentBuilder
    {
        return TenantVendor::query()
            ->select('id')
            ->whereColumn('tenant_vendors.vendor_id', 'commission_adjustments.vendor_id')
            ->where('tenant_vendors.tenant_id', $tenantId)
            ->limit(1);
    }

    public function index(Request $request): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();
        $paginator = CommissionAdjustment::where('tenant_id', $tenantId)
            ->select('commission_adjustments.*')
            ->addSelect(['tenant_vendor_id' => self::tenantVendorIdSubquery($tenantId)])
            // `vendor.translations` — the display name lives in
            // `vendor_translations`, so loading `vendor` alone would N+1.
            ->with(['vendor.translations', 'order:id,order_number'])
            ->filter($request->query())
            ->orderByDesc('created_at')
            ->paginate(ApiPagination::limit((int) $request->get('per_page', 15)));

        return $this->successResponse(
            new CommissionAdjustmentCollection($paginator),
            __('commission::app.adjustments.list-retrieved'),
        );
    }

    public function store(StoreCommissionAdjustmentRequest $request): JsonResponse
    {
        $user = Auth::guard('tenant-api')->user();
        $validated = $request->validated();

        $adjustment = $this->commissionService->recordAdjustment(new CommissionAdjustmentData(
            tenantId: $this->resolvedTenantId(),
            vendorId: (int) $validated['vendor_id'],
            currencyId: (int) $validated['currency_id'],
            amount: $validated['amount'],
            type: CommissionAdjustmentType::from((int) $validated['type']),
            idempotencyKey: $validated['idempotency_key'],
            reason: $validated['reason'] ?? null,
            orderId: isset($validated['order_id']) ? (int) $validated['order_id'] : null,
            orderItemId: isset($validated['order_item_id']) ? (int) $validated['order_item_id'] : null,
            orderItemCommissionId: isset($validated['order_item_commission_id']) ? (int) $validated['order_item_commission_id'] : null,
            metadata: $validated['metadata'] ?? null,
            actorId: $user?->id,
            actorType: $user ? get_class($user) : null,
        ));

        return $this->successResponse(
            new CommissionAdjustmentResource($adjustment),
            __($adjustment->wasRecentlyCreated ? 'commission::app.adjustments.created' : 'commission::app.adjustments.already-recorded'),
            $adjustment->wasRecentlyCreated ? 201 : 200,
        );
    }
}
