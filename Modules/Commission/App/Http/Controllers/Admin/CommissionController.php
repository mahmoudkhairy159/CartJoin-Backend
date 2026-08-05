<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Controllers\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Commission\App\Http\Resources\Tenant\Commission\OrderItemCommissionCollection;
use Modules\Commission\App\Http\Resources\Tenant\Commission\OrderItemCommissionResource;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Queries\ClawbackRatioQuery;
use Modules\Commission\App\Queries\CommissionByCategoryQuery;
use Modules\Commission\App\Queries\CommissionByVendorQuery;
use Modules\Commission\App\Queries\MarketplaceTakeRateQuery;

class CommissionController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
        $this->middleware('permission:commission.show')->only(['index', 'show']);
        $this->middleware('permission:commission.report')->only(['reports']);
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = OrderItemCommission::query()
            ->filter($request->query())
            ->orderByDesc('created_at')
            ->paginate((int) $request->get('per_page', 15));

        return $this->successResponse(
            new OrderItemCommissionCollection($paginator),
            __('commission::app.commissions.list-retrieved'),
        );
    }

    public function show(int $commission): JsonResponse
    {
        $found = OrderItemCommission::find($commission);
        if (! $found) {
            abort(404, __('commission::app.commissions.not-found'));
        }

        return $this->successResponse(
            new OrderItemCommissionResource($found),
            __('commission::app.commissions.retrieved'),
        );
    }

    public function reports(
        Request $request,
        CommissionByVendorQuery $byVendor,
        CommissionByCategoryQuery $byCategory,
        MarketplaceTakeRateQuery $takeRate,
        ClawbackRatioQuery $clawback,
    ): JsonResponse {
        $validated = $request->validate([
            'tenant_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $tenantId = isset($validated['tenant_id']) ? (int) $validated['tenant_id'] : 0;
        $from = $validated['from'] ?? null;
        $to = $validated['to'] ?? null;

        // When no tenant is specified, reports aggregate across all tenants
        // — only a platform admin with the report permission reaches here.
        if ($tenantId === 0) {
            return $this->successResponse([
                'message' => 'Specify a tenant_id for per-tenant reports (cross-tenant aggregation not supported in v1).',
            ]);
        }

        return $this->successResponse([
            'by_vendor' => $byVendor->execute($tenantId, $from, $to),
            'by_category' => $byCategory->execute($tenantId, $from, $to),
            'take_rate' => $takeRate->execute($tenantId, $from, $to),
            'clawback_ratio' => $clawback->execute($tenantId, $from, $to),
        ]);
    }
}
