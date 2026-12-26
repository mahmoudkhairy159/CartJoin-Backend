<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\PerPage;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Http\Requests\Vendor\ListRefundsRequest;
use Modules\Refund\App\Http\Resources\Vendor\Refund\RefundCollection;
use Modules\Refund\App\Http\Resources\Vendor\Refund\RefundResource;

class RefundController
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly RefundServiceInterface $refundService,
    ) {}

    /**
     * List refunds that touch order items owned by this vendor, within the
     * active tenant workspace. PII-redacted (RefundResource).
     */
    public function index(ListRefundsRequest $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $vendorId = $this->resolveVendorId();

        $paginator = $this->refundService->listForVendor(
            $vendorId,
            $tenantId,
            $request->safe()->except(['page', 'per_page']),
            PerPage::cap($request->validated('per_page')),
        );

        return $this->successResponse(
            new RefundCollection($paginator),
            __('refund::app.refunds.list-retrieved'),
        );
    }

    /**
     * Show a refund — only if it contains items owned by this vendor.
     */
    public function show(Request $request, int $refund): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $vendorId = $this->resolveVendorId();

        $found = $this->refundService->findForVendor($vendorId, $tenantId, $refund);

        if (! $found) {
            abort(404, __('refund::app.errors.not-found'));
        }

        // Items are already eager-loaded vendor-scoped by findForVendor();
        // calling load('items') here would replace them with the full,
        // cross-vendor set.
        return $this->successResponse(
            new RefundResource($found),
            __('refund::app.refunds.retrieved'),
        );
    }

    /**
     * The authenticated vendor admin's OWNING VENDOR id.
     *
     * `auth('vendor-api')` resolves a VendorAdmin, so `->id()` is that
     * admin's own primary key — NOT the vendor it belongs to. Always hop
     * through `->user()->vendor_id`, mirroring
     * ResolveVendorTenantMiddleware and Order's Vendor controller.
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
