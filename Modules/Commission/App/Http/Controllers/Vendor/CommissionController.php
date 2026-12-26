<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Commission\App\Contracts\CommissionLedgerServiceInterface;
use Modules\Commission\App\DTOs\CommissionLedgerScope;
use Modules\Commission\App\Http\Requests\Vendor\Commission\ListCommissionsRequest;
use Modules\Commission\App\Http\Resources\Vendor\Commission\OrderItemCommissionCollection;
use Modules\Commission\App\Http\Resources\Vendor\Commission\OrderItemCommissionResource;

class CommissionController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly CommissionLedgerServiceInterface $ledger)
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

    public function index(ListCommissionsRequest $request): JsonResponse
    {
        $paginator = $this->ledger->commissions(
            CommissionLedgerScope::vendor($this->resolvedTenantId(), $this->resolvedVendorId()),
            $request->validated(),
        );

        return $this->successResponse(
            new OrderItemCommissionCollection($paginator),
            __('commission::app.commissions.list-retrieved'),
        );
    }

    public function show(int $commission): JsonResponse
    {
        $found = $this->ledger->find(CommissionLedgerScope::vendor($this->resolvedTenantId(), $this->resolvedVendorId()), $commission);
        if (! $found) {
            abort(404, __('commission::app.commissions.not-found'));
        }

        return $this->successResponse(
            new OrderItemCommissionResource($found),
            __('commission::app.commissions.retrieved'),
        );
    }
}
