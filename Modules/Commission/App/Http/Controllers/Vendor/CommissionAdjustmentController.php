<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Controllers\Vendor;

use App\Support\ApiPagination;
use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Commission\App\Http\Resources\Vendor\CommissionAdjustment\CommissionAdjustmentCollection;
use Modules\Commission\App\Models\CommissionAdjustment;

class CommissionAdjustmentController extends Controller
{
    use ApiResponseTrait;

    public function __construct()
    {
        Auth::setDefaultDriver('vendor-api');
        $this->middleware('auth:vendor-api');
        $this->middleware('vendorPermission:commission.show');
    }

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
        $paginator = CommissionAdjustment::where('tenant_id', $this->resolvedTenantId())
            ->where('vendor_id', $this->resolvedVendorId())
            ->filter($request->query())
            // Resolves the resource's `currency` embed — a belongsTo, so one
            // query for the whole page rather than one per row.
            ->with('currency')
            ->orderByDesc('created_at')
            ->paginate(ApiPagination::limit((int) $request->get('per_page', 15)));

        return $this->successResponse(
            new CommissionAdjustmentCollection($paginator),
            __('commission::app.adjustments.list-retrieved'),
        );
    }
}
