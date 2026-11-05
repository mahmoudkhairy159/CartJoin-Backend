<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Controllers\Admin;

use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Commission\App\Http\Resources\Admin\Commission\OrderItemCommissionDropdownCollection;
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
        // `listDropdown` is a narrower projection of exactly what `index`
        // already returns, so it reuses `commission.show` rather than minting
        // a new ACL key.
        $this->middleware('permission:commission.show')->only(['index', 'show', 'listDropdown']);
        $this->middleware('permission:commission.report')->only(['reports']);
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = OrderItemCommission::query()
            // Display-only enrichment for the admin list: readable vendor and
            // order references on every row. `vendor_name` is a whenLoaded
            // field on the shared resource, so the tenant surface — which
            // loads only `vendor.translations` — keeps its exact shape.
            ->with([
                'vendor.translations',
                'order:id,order_number',
                'orderItem:id,product_name,variant_name,sku',
                'currency:id,code',
            ])
            ->filter($request->query())
            ->orderByDesc('created_at')
            ->paginate((int) $request->get('per_page', 15));

        return $this->successResponse(
            new OrderItemCommissionCollection($paginator),
            __('commission::app.commissions.list-retrieved'),
        );
    }

    /**
     * `GET /commissions/list-dropdown` — `{id, name}` options for the commission
     * picker on the adjustment form.
     *
     * The picker is the client-side half of the domain rules in
     * `CreateCommissionAdjustmentAction::validate()`: a linked commission must
     * match the adjustment's tenant **and** vendor **and** currency, and a
     * mismatch is a 422 under the literal `commission` key, which maps onto no
     * form field. Scoping the option list by those same three filters is what
     * keeps that error unreachable rather than merely explained.
     *
     * `search` maps onto `dropdownSearch` — the ledger's `search()` matches
     * vendor and tenant names, which is not how anyone looks for one
     * commission row.
     */
    public function listDropdown(Request $request): JsonResponse
    {
        $filters = $request->only([
            'tenantId', 'vendorId', 'currencyId', 'orderId', 'orderItemId', 'status',
        ]);

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $filters['dropdownSearch'] = $search;
        }

        $paginator = OrderItemCommission::query()
            ->with(['order:id,order_number', 'currency:id,code'])
            ->filter($filters)
            ->orderByDesc('id')
            ->paginate(AdminDropdown::perPageFromRequestDefault(20));

        return $this->successResponse(new OrderItemCommissionDropdownCollection($paginator));
    }

    public function show(int $commission): JsonResponse
    {
        $found = OrderItemCommission::query()
            ->with([
                'vendor.translations',
                'order:id,order_number',
                'orderItem:id,product_name,variant_name,sku',
                'currency:id,code',
            ])
            ->find($commission);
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
