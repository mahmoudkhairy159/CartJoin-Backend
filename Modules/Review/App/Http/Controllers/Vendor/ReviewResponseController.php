<?php

declare(strict_types=1);

namespace Modules\Review\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Review\App\Contracts\ReviewServiceInterface;
use Modules\Review\App\Exceptions\ReviewValidationException;
use Modules\Review\App\Http\Requests\Vendor\Review\VendorRespondRequest;
use Modules\Review\App\Http\Resources\Vendor\Review\ReviewCollection;
use Modules\Review\App\Http\Resources\Vendor\Review\ReviewResource;

/**
 * Vendor-scoped reviews: read reviews on own products within the active
 * workspace, and post exactly one public reply per review (REQ-071-004).
 * Wrong-vendor access returns 404, never 403.
 */
class ReviewResponseController
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly ReviewServiceInterface $reviewService,
    ) {}

    /**
     * Reviews that touch this vendor's products, within the active workspace.
     */
    public function index(Request $request): JsonResponse
    {
        $paginator = $this->reviewService->listForVendor(
            $this->resolveVendorId(),
            $this->resolveTenantId($request),
            $request->query(),
            (int) $request->get('per_page', 15),
        );

        return $this->successResponse(
            new ReviewCollection($paginator),
            __('review::app.reviews.list-retrieved'),
        );
    }

    public function show(Request $request, int $review): JsonResponse
    {
        $found = $this->findOwnOr404($request, $review);

        return $this->successResponse(
            // loadMissing, not load: findForVendor() already eager-loads
            // `responses` (and `product`) for the has_vendor_response flag, so
            // an unconditional load() would re-query it for no change in shape.
            new ReviewResource($found->loadMissing(['images', 'responses'])),
            __('review::app.reviews.retrieved'),
        );
    }

    /**
     * One public reply per review on a vendor's own product.
     */
    public function respond(VendorRespondRequest $request, int $review): JsonResponse
    {
        $vendorId = $this->resolveVendorId();
        $tenantId = $this->resolveTenantId($request);

        // Resolve through the vendor-scoped read so a wrong-vendor attempt
        // returns 404 before we attempt the write.
        $found = $this->reviewService->findForVendor($vendorId, $tenantId, $review);

        if (! $found) {
            abort(404, __('review::app.errors.not-found'));
        }

        try {
            $response = $this->reviewService->respond(
                $found,
                (string) $request->input('body'),
                $request->user('vendor-api'),
                $vendorId,
                $tenantId,
            );
        } catch (ReviewValidationException $e) {
            return $e->render();
        }

        return $this->successResponse(
            ['id' => $response->id],
            __('review::app.reviews.responded'),
            201,
        );
    }

    protected function findOwnOr404(Request $request, int $reviewId)
    {
        $found = $this->reviewService->findForVendor(
            $this->resolveVendorId(),
            $this->resolveTenantId($request),
            $reviewId,
        );

        if (! $found) {
            abort(404, __('review::app.errors.not-found'));
        }

        return $found;
    }

    /**
     * The authenticated vendor admin's OWNING VENDOR id.
     *
     * `auth('vendor-api')` resolves a VendorAdmin, so `->id()` is that
     * admin's own primary key — NOT the vendor it belongs to. Always hop
     * through `->vendor_id`, mirroring ResolveVendorTenantMiddleware.
     */
    protected function resolveVendorId(): int
    {
        return (int) auth('vendor-api')->user()?->vendor_id;
    }

    /**
     * The active tenant workspace, as validated and merged by
     * ResolveVendorTenantMiddleware.
     */
    protected function resolveTenantId(Request $request): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }
}
