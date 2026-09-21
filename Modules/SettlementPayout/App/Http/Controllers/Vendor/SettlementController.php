<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Http\Requests\Vendor\Settlement\ExportSettlementRequest;
use Modules\SettlementPayout\App\Http\Resources\Vendor\Settlement\SettlementCollection;
use Modules\SettlementPayout\App\Http\Resources\Vendor\Settlement\SettlementResource;
use Modules\SettlementPayout\App\Jobs\ExportSettlementStatementJob;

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

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->service->listSettlementsForVendor(
            $this->resolvedTenantId(),
            $this->resolvedVendorId(),
            $request->query(),
            (int) $request->get('per_page', 15),
            // `currency` resolves SettlementResource's embed; it is a belongsTo,
            // so it costs one query for the page, not one per row.
            ['lines', 'currency'],
        );

        return $this->successResponse(
            new SettlementCollection($paginator),
            __('settlementpayout::app.settlements.list-retrieved'),
        );
    }

    public function show(int $settlement): JsonResponse
    {
        $found = $this->service->findSettlementForVendor(
            $this->resolvedTenantId(),
            $this->resolvedVendorId(),
            $settlement,
            // `lines.currency` resolves SettlementLineResource's embed for the
            // detail table; `currency` resolves the header's.
            ['lines', 'lines.currency', 'payouts', 'currency'],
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

    public function export(ExportSettlementRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $vendorId = $this->resolvedVendorId();
        $user = Auth::guard('vendor-api')->user();

        ExportSettlementStatementJob::dispatch(
            $this->resolvedTenantId(),
            $vendorId,
            (int) $validated['currency_id'],
            $validated['from'],
            $validated['to'],
            $user?->id,
            $user ? get_class($user) : null,
        );

        return $this->messageResponse(__('settlementpayout::app.settlements.export-queued'), true, 202);
    }
}
