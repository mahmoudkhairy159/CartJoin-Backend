<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Controllers\Vendor;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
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
        return (int) request()->input('tenant_id');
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
            ['lines'],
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
            ['lines', 'payouts'],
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

    public function export(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'vendor_id' => ['nullable', 'integer', 'min:1'],
            'currency_id' => ['required', 'integer', 'min:1'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date'],
        ]);

        $vendorId = $this->resolvedVendorId();
        $user = Auth::guard('vendor-api')->user();

        \Modules\SettlementPayout\App\Jobs\ExportSettlementStatementJob::dispatch(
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
