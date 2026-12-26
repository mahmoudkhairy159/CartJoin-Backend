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
use Modules\Commission\App\Http\Requests\Vendor\CommissionAdjustment\ListCommissionAdjustmentsRequest;
use Modules\Commission\App\Http\Resources\Vendor\CommissionAdjustment\CommissionAdjustmentCollection;

class CommissionAdjustmentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly CommissionLedgerServiceInterface $ledger)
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

    public function index(ListCommissionAdjustmentsRequest $request): JsonResponse
    {
        $paginator = $this->ledger->adjustments(
            CommissionLedgerScope::vendor($this->resolvedTenantId(), $this->resolvedVendorId()),
            $request->validated(),
        );

        return $this->successResponse(
            new CommissionAdjustmentCollection($paginator),
            __('commission::app.adjustments.list-retrieved'),
        );
    }
}
