<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cms\App\Support\StorefrontTenantResolver;
use Modules\Storefront\App\Contracts\StorefrontCompositionServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontDesignServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\Http\Resources\User\Storefront\AnnouncementBarResource;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;

/**
 * Public composition / BFF surface (REQ-073-002 / 004 / 005).
 *
 * Guest-accessible (no `auth:user-api`). The tenant is resolved via the shared
 * StorefrontTenantResolver (auth claim -> host subdomain -> validated
 * X-Tenant-Id header) and an unresolvable/invalid tenant returns 404, never
 * 403 (anti-enumeration). The MaintenanceModeMiddleware on the route group
 * short-circuits to 503 before the controller when maintenance is on.
 *
 * `tenant_id` never appears in any response — enforced in the composition
 * service and asserted by TenantLeakTest.
 */
class StorefrontController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected StorefrontTenantResolver $tenantResolver,
        protected StorefrontCompositionServiceInterface $compositionService,
        protected StorefrontSettingsServiceInterface $settingsService,
        protected StorefrontDesignServiceInterface $designService,
    ) {
        // No auth middleware — storefront browsing is public (guests allowed).
    }

    public function home(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenant($request);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }

        $payload = $this->compositionService->home(
            $tenantId,
            app()->getLocale(),
            $this->currencyId($request),
        );
        return $this->successResponse($payload)->header('Cache-Control', 'no-store, private');
    }

    public function facets(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenant($request);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }

        return $this->successResponse($this->compositionService->facets($tenantId,
            $request->only(['search', 'categoryId', 'brandId', 'vendorId', 'inStock', 'minRating']), $this->currencyId($request)))
            ->header('Cache-Control', 'private, no-store');
    }

    public function products(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenant($request);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }

        $perPage = min(48, ApiPagination::limit($request->query('per_page'), 12));

        $journey = app(\Modules\Storefront\App\Contracts\ShoppingMeasurementRequestContextInterface::class)->forRequest($request);
        $payload = $this->compositionService->productListing(
            $request->only(['search', 'categoryId', 'brandId', 'minRating', 'attributeValueId', 'vendorId', 'minPrice', 'maxPrice', 'sort', 'inStock', 'page']),
            $tenantId,
            app()->getLocale(),
            $this->currencyId($request),
            $perPage,
            $journey?->journeyId,
        );

        return $this->successResponse($payload)->header('Cache-Control', 'private, no-store');
    }

    public function productDetail(Request $request, string $slug): JsonResponse
    {
        $tenantId = $this->resolveTenant($request);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }

        $payload = $this->compositionService->productDetail(
            $slug,
            $tenantId,
            app()->getLocale(),
            $this->currencyId($request),
        );

        // A null product means not-found / unpublished / suspended-vendor.
        if (($payload['product'] ?? null) === null) {
            return $this->errorResponse([], __('storefront::app.product.not-found'), 404);
        }

        return $this->successResponse($payload)->header('Cache-Control', 'no-store, private');
    }

    public function publicSettings(
        Request $request,
        \Modules\Settings\App\Contracts\FeatureReleaseServiceInterface $releases,
        \Modules\Settings\App\Contracts\StorefrontEarlyAccessInterface $earlyAccess,
    ): JsonResponse
    {
        $tenantId = $this->resolveTenant($request);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }

        $settings = $this->settingsService->get($tenantId);
        $publication = $this->publishedDesign($tenantId);
        $footer = ($publication['design']->footer ?? []) + $settings->only(['social_links', 'footer_copyright_text']);

        // Public-safe subset only — never maintenance_mode internals or tenant_id.
        return $this->successResponse([
            'guest_checkout_enabled' => (bool) $settings->guest_checkout_enabled,
            'buyer_capabilities' => [
                'flash_sales' => $releases->allows($tenantId),
                'catalog_quick_filters' => $earlyAccess->available($tenantId),
            ],
            'default_locale' => app(\Modules\Settings\App\Contracts\TenantSettingServiceInterface::class)->findByTenantId($tenantId)?->default_locale,
            'canonical_origin' => app(\Modules\Seo\App\Support\StorefrontSeoUrls::class)->origin($tenantId),
            'announcement_bar' => AnnouncementBarResource::make(
                $settings, $publication['design']->announcement_text[app()->getLocale()] ?? null,
            )->resolve($request),
            'branding' => [
                'logo_url' => $settings->logo_url,
                'favicon_url' => $settings->favicon_url,
            ],
            ...$publication,
            ...$footer,
            'cookie_consent_enabled' => (bool) $settings->cookie_consent_enabled,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function purchaseAvailability(Request $request, EntitlementServiceInterface $entitlements): JsonResponse
    {
        $tenantId = $this->resolveTenant($request);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId->header('Cache-Control', 'no-store, private');
        }

        return $this->successResponse([
            'new_purchases_available' => $entitlements->canPlaceOrder($tenantId),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function publicDesign(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenant($request);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }

        return $this->successResponse($this->publishedDesign($tenantId))
            ->header('Cache-Control', 'no-store, private');
    }

    private function publishedDesign(int $tenantId): array
    {
        return [
            'design' => $this->designService->published($tenantId),
            'preview_tenant_key' => $this->designService->previewTenantKey($tenantId),
        ];
    }

    /**
     * Resolve the tenant, or return a 404 JsonResponse when unresolvable.
     */
    protected function resolveTenant(Request $request): JsonResponse|int|null
    {
        $tenantId = $this->tenantResolver->resolve($request);

        if ($tenantId === null) {
            return $this->errorResponse([], __('basemodule::app.not-found'), 404);
        }

        return $tenantId;
    }

    protected function currencyId(Request $request): int
    {
        return (int) $request->integer('currency_id', 0);
    }
}
