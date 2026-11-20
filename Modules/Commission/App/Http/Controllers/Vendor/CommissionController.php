<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Commission\App\Http\Resources\Vendor\Commission\OrderItemCommissionCollection;
use Modules\Commission\App\Http\Resources\Vendor\Commission\OrderItemCommissionResource;
use Modules\Commission\App\Models\OrderItemCommission;

class CommissionController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly CommissionServiceInterface $commissions)
    {
        Auth::setDefaultDriver('vendor-api');
        $this->middleware('auth:vendor-api');
        $this->middleware('vendorPermission:commission.show');
    }

    /**
     * Tenant id resolved by ResolveVendorTenantMiddleware (mounted on the
     * vendor route group) — it is available on the request, never the body.
     */
    protected function resolvedTenantId(): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }

    protected function resolvedVendorId(): int
    {
        return (int) Auth::guard('vendor-api')->user()->vendor_id;
    }

    public function index(Request $request): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();
        $vendorId = $this->resolvedVendorId();

        $paginator = OrderItemCommission::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->filter($request->query())
            // `order`/`orderItem`/`currency` resolve the resource's order
            // label, product-identity and currency embeds. All three are
            // belongsTo, so they cost one query each for the whole page.
            ->with(['adjustments', 'order', 'orderItem', 'currency'])
            ->orderByDesc('created_at')
            ->paginate(ApiPagination::limit((int) $request->get('per_page', 15)));
        foreach ($paginator as $row) {
            $row->setAttribute('fee_summary', $this->commissions->feeSummary($row));
        }

        return $this->successResponse(
            new OrderItemCommissionCollection($paginator),
            __('commission::app.commissions.list-retrieved'),
        );
    }

    public function show(int $commission): JsonResponse
    {
        $tenantId = $this->resolvedTenantId();
        $vendorId = $this->resolvedVendorId();

        $found = OrderItemCommission::where('id', $commission)
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->with(['adjustments', 'order', 'orderItem', 'currency'])
            ->first();

        // 404, not 403 — cross-vendor ids must not leak existence.
        if (! $found) {
            abort(404, __('commission::app.commissions.not-found'));
        }
        $found->setAttribute('fee_summary', $this->commissions->feeSummary($found));

        return $this->successResponse(
            new OrderItemCommissionResource($found),
            __('commission::app.commissions.retrieved'),
        );
    }
}
