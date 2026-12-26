<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Controllers\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Http\Requests\Admin\ListSettlementsRequest;
use Modules\SettlementPayout\App\Http\Requests\Admin\ListSettlementLinesRequest;
use Modules\SettlementPayout\App\Http\Resources\Admin\Settlement\SettlementCollection;
use Modules\SettlementPayout\App\Http\Resources\Admin\Settlement\SettlementLineCollection;
use Modules\SettlementPayout\App\Http\Resources\Admin\Settlement\SettlementResource;

/**
 * Platform-admin cross-tenant settlement reads (REQ-058-018). Access is
 * explicit and permission-gated; no writes are exposed on this surface.
 */
class SettlementController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly SettlementPayoutServiceInterface $service,
    ) {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
        $this->middleware('permission:settlements.show-all');
    }

    public function show(int $settlement): JsonResponse
    {
        return $this->successResponse(
            new SettlementResource($this->service->findSettlementForAdmin($settlement)),
            __('settlementpayout::app.settlements.retrieved'),
        );
    }

    public function lines(ListSettlementLinesRequest $request, int $settlement): JsonResponse
    {
        return $this->successResponse(
            new SettlementLineCollection(
                $this->service->listSettlementLinesForAdmin($settlement, $request->filters(), (int) $request->validated('per_page', 15)),
            ),
            __('settlementpayout::app.settlements.lines-retrieved'),
        );
    }

    public function index(ListSettlementsRequest $request): JsonResponse
    {
        $paginator = $this->service->listAllSettlements(
            $request->filters(),
            (int) $request->validated('per_page', 15),
            // Display-only enrichment: the vendor relation feeds the readable
            // vendor name on list rows (whole relation — Vendor is translatable,
            // never column-projected).
            ['lines', 'vendor', 'currency:id,code'],
        );

        return $this->successResponse(
            new SettlementCollection($paginator),
            __('settlementpayout::app.settlements.list-retrieved'),
        );
    }
}
