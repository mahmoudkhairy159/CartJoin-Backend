<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Arr;
use Modules\SettlementPayout\App\Contracts\SellerBalanceServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Http\Requests\Vendor\ListPayoutsRequest;
use Modules\SettlementPayout\App\Http\Resources\Vendor\Payout\PayoutCollection;
use Modules\SettlementPayout\App\Http\Resources\Vendor\Payout\PayoutResource;

/**
 * Read-only vendor payout reads (US5 / REQ-058-017). Dual-scoped; no writes.
 */
class PayoutController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly SettlementPayoutServiceInterface $service,
        protected readonly SellerBalanceServiceInterface $balances,
    ) {
        Auth::setDefaultDriver('vendor-api');
        $this->middleware('auth:vendor-api');
        $this->middleware('vendorPermission:payouts.show');
    }

    protected function resolvedTenantId(): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }

    protected function resolvedVendorId(): int
    {
        return (int) Auth::guard('vendor-api')->user()->vendor_id;
    }

    public function index(ListPayoutsRequest $request): JsonResponse
    {
        $paginator = $this->service->listPayoutsForVendor(
            $this->resolvedTenantId(),
            $this->resolvedVendorId(),
            $request->filters(),
            (int) $request->validated('per_page', 15),
            // Resolves PayoutResource's `currency` and `settlement` embeds;
            // both belongsTo, so one query each for the page rather than one
            // per row.
            ['currency', 'settlement'],
        );

        return $this->successResponse(
            new PayoutCollection($paginator),
            __('settlementpayout::app.payouts.list-retrieved'),
        );
    }

    public function show(int $payout): JsonResponse
    {
        $found = $this->service->findPayoutForVendor(
            $this->resolvedTenantId(),
            $this->resolvedVendorId(),
            $payout,
            ['currency', 'settlement'],
        );

        if (! $found) {
            abort(404, __('settlementpayout::app.errors.payout-not-found'));
        }

        return $this->successResponse(
            new PayoutResource($found),
            __('settlementpayout::app.payouts.retrieved'),
        );
    }

    public function balance(int $currency): JsonResponse
    {
        return $this->successResponse(Arr::only(
            $this->balances->show($this->resolvedTenantId(), $this->resolvedVendorId(), $currency),
            ['currency_id', 'payable', 'receivable', 'pending_payouts', 'held_payouts', 'paid_payouts', 'available_to_payout'],
        ));
    }
}
