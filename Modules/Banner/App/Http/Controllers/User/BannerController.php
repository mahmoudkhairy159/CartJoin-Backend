<?php

declare(strict_types=1);

namespace Modules\Banner\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Banner\App\Contracts\BannerServiceInterface;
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
        foreach (['user-api', 'tenant-api', 'vendor-api'] as $guard) {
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
     */
    public function showByPlacement(string $placement): JsonResponse
    {
        try {
            $tenantId = $this->resolvedTenantId();

            $banners = $this->bannerService->getActiveBanners($placement, $tenantId);

            return $this->successResponse(new BannerCollection($banners));
        } catch (\Exception $e) {
            // Unknown placement key or not-found → 404 (Principle I style).
            $message = $e->getMessage() ?: __('banner::app.banners.not-found');
            $isNotFound = str_contains(strtolower($message), 'not found')
                || str_contains(strtolower($message), 'placement');

            return $this->errorResponse(
                [],
                $message,
                $isNotFound ? 404 : 500,
            );
        }
    }
}
