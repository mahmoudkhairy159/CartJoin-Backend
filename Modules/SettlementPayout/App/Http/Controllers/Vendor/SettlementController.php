<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Http\Requests\Vendor\ListSettlementsRequest;
use Modules\SettlementPayout\App\Http\Requests\Vendor\ListSettlementLinesRequest;
use Modules\SettlementPayout\App\Http\Requests\Vendor\ShowSettlementRequest;
use Modules\SettlementPayout\App\Http\Resources\Admin\Settlement\SettlementLineCollection;
use Modules\SettlementPayout\App\Http\Resources\Vendor\Settlement\SettlementCollection;
use Modules\SettlementPayout\App\Http\Resources\Vendor\Settlement\SettlementResource;

/**
 * Read-only vendor settlement reads (US5 / REQ-058-017). Every query is
 * dual-scoped: authenticated vendor + resolved tenant + approved link. There
 * are NO write routes on this surface by construction.
 */
class SettlementController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly SettlementPayoutServiceInterface $service,
    ) {
        Auth::setDefaultDriver('vendor-api');
        $this->middleware('auth:vendor-api');
        $this->middleware('vendorPermission:settlements.show');
    }

    /**
     * Tenant id resolved by ResolveVendorTenantMiddleware (mounted on the
     * vendor route group) — available on the request, never the body.
     */
    protected function resolvedTenantId(): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }

    protected function resolvedVendorId(): int
    {
        return (int) Auth::guard('vendor-api')->user()->vendor_id;
    }

    public function index(ListSettlementsRequest $request): JsonResponse
    {
        $paginator = $this->service->listSettlementsForVendor(
            $this->resolvedTenantId(),
            $this->resolvedVendorId(),
            $request->filters(),
            (int) $request->validated('per_page', 15),
            // `currency` resolves SettlementResource's embed; it is a belongsTo,
            // so it costs one query for the page, not one per row.
            ['lines', 'currency'],
        );

        return $this->successResponse(
            new SettlementCollection($paginator),
            __('settlementpayout::app.settlements.list-retrieved'),
        );
    }

    public function show(ShowSettlementRequest $request, int $settlement): JsonResponse
    {
        $found = $this->service->findSettlementForVendor(
            $this->resolvedTenantId(),
            $this->resolvedVendorId(),
            $settlement,
            $request->validated('include_lines', true) ? ['lines.currency', 'payouts.currency', 'currency'] : ['payouts.currency', 'currency'],
        );

        // 404, not 403 — cross-scope ids must not leak existence.
        if (! $found) {
            abort(404, __('settlementpayout::app.errors.settlement-not-found'));
        }

        return $this->successResponse(
            new SettlementResource($found),
            __('settlementpayout::app.settlements.retrieved'),
        );
    }

    public function lines(ListSettlementLinesRequest $request, int $settlement): JsonResponse
    {
        return $this->successResponse(
            new SettlementLineCollection($this->service->listSettlementLinesForVendor($this->resolvedTenantId(), $this->resolvedVendorId(),
                $settlement, $request->filters(), max(1, min(100, (int) $request->validated('per_page', 15))))),
            __('settlementpayout::app.settlements.lines-retrieved'),
        );
    }
}
