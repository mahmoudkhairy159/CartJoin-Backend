<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Controllers\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Http\Requests\Admin\Payout\HoldPayoutRequest;
use Modules\SettlementPayout\App\Http\Resources\Tenant\Payout\PayoutCollection;
use Modules\SettlementPayout\App\Http\Resources\Tenant\Payout\PayoutResource;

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
        $this->middleware('permission:payouts.show-all|payouts.reconcile')->only(['index']);
        $this->middleware('permission:payouts.hold')->only(['hold', 'release']);
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->service->listAllPayouts(
            $request->query(),
            (int) $request->get('per_page', 15),
            ['settlement'],
        );

        return $this->successResponse(
            new PayoutCollection($paginator),
            __('settlementpayout::app.payouts.list-retrieved'),
        );
    }

    public function hold(int $payout, HoldPayoutRequest $request): JsonResponse
    {
        $user = Auth::guard('admin-api')->user();
        // Admin hold operates cross-tenant; the service resolves the tenant
        // from the payout itself for the scoped update.
        $tenantId = (int) \Modules\SettlementPayout\App\Models\Payout::where('id', $payout)->value('tenant_id');

        $updated = $this->service->hold(
            $tenantId,
            $payout,
            $request->validated('reason'),
            $user?->id,
            $user ? get_class($user) : null,
        );

        return $this->successResponse(
            new PayoutResource($updated),
            __('settlementpayout::app.payouts.held'),
        );
    }

    public function release(int $payout): JsonResponse
    {
        $user = Auth::guard('admin-api')->user();
        $tenantId = (int) \Modules\SettlementPayout\App\Models\Payout::where('id', $payout)->value('tenant_id');

        $updated = $this->service->release(
            $tenantId,
            $payout,
            'admin-release:'.$payout.':'.Str::uuid()->toString(),
            $user?->id,
            $user ? get_class($user) : null,
        );

        return $this->successResponse(
            new PayoutResource($updated),
            __('settlementpayout::app.payouts.released'),
        );
    }
}
