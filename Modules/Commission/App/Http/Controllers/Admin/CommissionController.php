<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Controllers\Admin;

use App\Support\ApiPagination;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Commission\App\Contracts\CommissionFinanceReportInterface;
use Modules\Commission\App\Http\Requests\Admin\Commission\CommissionReportRequest;
use Modules\Commission\App\Http\Resources\Admin\Commission\OrderItemCommissionDropdownCollection;
use Modules\Commission\App\Http\Resources\Tenant\Commission\OrderItemCommissionCollection;
use Modules\Commission\App\Http\Resources\Tenant\Commission\OrderItemCommissionResource;
use Modules\Commission\App\Models\OrderItemCommission;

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
            ->paginate(ApiPagination::limit((int) $request->get('per_page', 15)));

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

    public function reports(CommissionReportRequest $request, CommissionFinanceReportInterface $reports): JsonResponse
    {
        $validated = $request->validated();
        return $this->successResponse($reports->forAdmin(
            (int) $validated['tenant_id'],
            $validated['from'] ?? null,
            $validated['to'] ?? null,
        ));
    }
}
