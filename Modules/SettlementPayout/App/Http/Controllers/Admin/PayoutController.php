<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Controllers\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Http\Requests\Admin\ListPayoutHistoryRequest;
use Modules\SettlementPayout\App\Http\Requests\Admin\Payout\HoldPayoutRequest;
use Modules\SettlementPayout\App\Http\Requests\Admin\ListPayoutsRequest;
use Modules\SettlementPayout\App\Http\Resources\Admin\Payout\PayoutCollection;
use Modules\SettlementPayout\App\Http\Resources\Admin\Payout\PayoutResource;
use Modules\SettlementPayout\App\Http\Resources\FinancePayout\PayoutEventCollection;
use Modules\SettlementPayout\App\Support\PayoutActionKey;

/**
 * Platform-admin payout operations: reconciliation filters and explicit
 * hold/release (REQ-058-018). Holds are audited via the held_by morph.
 */
class PayoutController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly SettlementPayoutServiceInterface $service,
    ) {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
        $this->middleware('permission:payouts.reconcile')->only(['index', 'history']);
        $this->middleware('permission:payouts.hold')->only(['hold', 'release']);
    }

    public function index(ListPayoutsRequest $request): JsonResponse
    {
        $paginator = $this->service->listAllPayouts(
            $request->filters(),
            (int) $request->validated('per_page', 15),
            // Display-only enrichment: readable vendor + settlement references
            // on list rows (settlement_number is a plain column, so it is the
            // one relation here that is safe to column-project; vendor is
            // translatable and loaded whole).
            ['settlement:id,settlement_number', 'vendor', 'currency:id,code'],
        );

        return $this->successResponse(
            new PayoutCollection($paginator),
            __('settlementpayout::app.payouts.list-retrieved'),
        );
    }

    public function hold(int $payout, HoldPayoutRequest $request): JsonResponse
    {
        $user = Auth::guard('admin-api')->user();
        $updated = $this->service->holdForAdmin(
            $payout,
            $request->validated('reason'),
            PayoutActionKey::fromRequest($request),
            $user?->id,
            $user ? get_class($user) : null,
        );

        return $this->successResponse(
            new PayoutResource($updated),
            __('settlementpayout::app.payouts.held'),
        );
    }

    public function history(ListPayoutHistoryRequest $request, int $payout): JsonResponse
    {
        $events = $this->service->listPayoutHistory(null, $payout, (int) $request->validated('per_page', 15));

        return $this->successResponse(new PayoutEventCollection($events));
    }

    public function release(int $payout, Request $request): JsonResponse
    {
        $user = Auth::guard('admin-api')->user();
        $updated = $this->service->releaseForAdmin(
            $payout,
            PayoutActionKey::fromRequest($request),
            $user?->id,
            $user ? get_class($user) : null,
        );

        return $this->successResponse(
            new PayoutResource($updated),
            __('settlementpayout::app.payouts.released'),
        );
    }
}
