<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Http\Requests\Vendor\OrderReturn\ListVendorReturnsRequest;
use Modules\OrderReturn\App\Http\Requests\Vendor\OrderReturn\InspectReturnRequest;
use Modules\OrderReturn\App\Http\Resources\Vendor\OrderReturn\ReturnRequestCollection;
use Modules\OrderReturn\App\Http\Resources\Vendor\OrderReturn\ReturnRequestResource;

/**
 * Vendor-scoped returns: read own lines, record an advisory verdict on them
 * (REQ-053-003). Nothing on this surface can move a return's status.
 */
class OrderReturnController
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly ReturnServiceInterface $returnService,
    ) {}

    /**
     * Returns that touch this vendor's lines, within the active workspace.
     */
    public function index(ListVendorReturnsRequest $request): JsonResponse
    {
        $paginator = $this->returnService->listForVendor(
            $this->resolveVendorId(),
            $this->resolveTenantId($request),
            $request->safe()->except(['page', 'per_page']),
            (int) ($request->validated('per_page') ?? 15),
        );

        return $this->successResponse(
            new ReturnRequestCollection($paginator),
            __('orderreturn::app.returns.list-retrieved'),
        );
    }

    public function show(Request $request, int $return): JsonResponse
    {
        $found = $this->findOwnOr404($request, $return);

        // Items are already eager-loaded vendor-scoped by findForVendor();
        // calling load('items') here would replace them with the full,
        // cross-vendor set and leak a competitor's lines.
        return $this->successResponse(
            new ReturnRequestResource($found),
            __('orderreturn::app.returns.retrieved'),
        );
    }

    /**
     * Advisory line inspection. Lines this vendor does not own are silently
     * skipped by the service — the same anti-enumeration posture as the 404
     * on the request itself.
     */
    public function inspect(InspectReturnRequest $request, int $return): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $vendorId = $this->resolveVendorId();

        $found = $this->findOwnOr404($request, $return);

        $this->returnService->recordVendorInspection(
            $found,
            $vendorId,
            $tenantId,
            $request->input('items'),
        );

        // Re-resolve so the response carries vendor-scoped items again:
        // recordVendorInspection() returns a fresh() model with ALL lines.
        $refreshed = $this->returnService->findForVendor($vendorId, $tenantId, $return);

        return $this->successResponse(
            new ReturnRequestResource($refreshed),
            __('orderreturn::app.returns.inspected'),
        );
    }

    protected function findOwnOr404(Request $request, int $returnId)
    {
        $found = $this->returnService->findForVendor(
            $this->resolveVendorId(),
            $this->resolveTenantId($request),
            $returnId,
        );

        if (! $found) {
            abort(404, __('orderreturn::app.errors.not-found'));
        }

        return $found;
    }

    /**
     * The authenticated vendor admin's OWNING VENDOR id.
     *
     * `auth('vendor-api')` resolves a VendorAdmin, so `->id()` is that
     * admin's own primary key — NOT the vendor it belongs to. Always hop
     * through `->user()->vendor_id`, mirroring ResolveVendorTenantMiddleware
     * and Refund's Vendor controller.
     */
    protected function resolveVendorId(): int
    {
        return (int) auth('vendor-api')->user()?->vendor_id;
    }

    /**
     * The active tenant workspace, as validated and merged by
     * ResolveVendorTenantMiddleware (which also enforces the `approved`
     * `tenant_vendors` link and 404s otherwise).
     */
    protected function resolveTenantId(Request $request): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }
}
