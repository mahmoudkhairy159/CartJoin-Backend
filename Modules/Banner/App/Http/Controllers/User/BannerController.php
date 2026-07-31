<?php

declare(strict_types=1);

namespace Modules\Banner\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Banner\App\Contracts\BannerServiceInterface;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\resources\User\Banner\BannerCollection;

/**
 * Storefront banner endpoint.
 *
 * NOTE on tenant resolution: this codebase does not yet have a guest/subdomain
 * tenant resolver — every storefront endpoint (Product, Category, Banner)
 * derives the tenant from the authenticated `user-api` user. When guest
 * storefront access lands, a request-level tenant resolver (e.g. subdomain
 * middleware) should replace `resolvedTenantId()` here.
 */
class BannerController extends Controller
{
    use ApiResponseTrait;

    protected string $guard = 'user-api';

    public function __construct(
        protected BannerServiceInterface $bannerService
    ) {
        Auth::setDefaultDriver($this->guard);
        $this->middleware('auth:'.$this->guard);
    }

    /**
     * Resolve the tenant from the authenticated storefront user.
     */
    protected function resolvedTenantId(): int
    {
        foreach (['user-api', 'tenant-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                $tenantId = Auth::guard($guard)->user()->tenant_id;
                abort_if($tenantId === null, 401);

                return (int) $tenantId;
            }
        }

        abort(401);
    }

    /**
     * GET /api/user/v1/banners/{placement}
     *
     * Returns the active, schedule-valid banners for the placement on the
     * authenticated tenant's storefront. Served from cache.
     *
     * An unknown placement key returns 404; the tenant is always taken from
     * the resolved guard, never from the request.
     */
    public function showByPlacement(string $placement): JsonResponse
    {
        // Resolve the placement key up front. An unknown key is a 404 and is
        // decided structurally — never by sniffing an exception message, which
        // would misclassify under a non-English locale.
        if (BannerPlacement::fromKey($placement) === null) {
            return $this->errorResponse([], __('banner::app.banners.not-found'), 404);
        }

        // Resolved outside the try: abort(401) here must surface as a 401,
        // not be swallowed and remapped by the catch below.
        $tenantId = $this->resolvedTenantId();

        try {
            $banners = $this->bannerService->getActiveBanners($placement, $tenantId);

            return $this->successResponse(new BannerCollection($banners));
        } catch (\Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500,
            );
        }
    }
}
