<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cms\App\Support\StorefrontTenantResolver;
use Modules\Storefront\App\Contracts\StorefrontCompositionServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontDesignServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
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
            $this->locale($request),
            $this->currencyId($request),
        );
        // Read publication separately from the cached catalog composition.
        $payload['settings']['design'] = $this->designService->published($tenantId);

        return $this->successResponse($payload);
    }

    public function facets(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenant($request);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }

        return $this->successResponse($this->compositionService->facets($tenantId,
            $request->only(['search', 'categoryId', 'brandId', 'vendorId', 'inStock', 'minRating']), $this->currencyId($request)));
    }

    public function products(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenant($request);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }

        $perPage = (int) $request->integer('per_page', 12);
        $perPage = max(1, min(48, $perPage));

        $payload = $this->compositionService->productListing(
            $request->only(['search', 'categoryId', 'brandId', 'minRating', 'attributeValueId', 'vendorId', 'minPrice', 'maxPrice', 'sort', 'inStock']),
            $tenantId,
            $this->locale($request),
            $this->currencyId($request),
            $perPage,
        );

        return $this->successResponse($payload);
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
            $this->locale($request),
            $this->currencyId($request),
        );

        // A null product means not-found / unpublished / suspended-vendor.
        if (($payload['product'] ?? null) === null) {
            return $this->errorResponse([], __('storefront::app.product.not-found'), 404);
        }

        return $this->successResponse($payload);
    }

    public function publicSettings(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenant($request);
        if ($tenantId instanceof JsonResponse) {
            return $tenantId;
        }

        $settings = $this->settingsService->get($tenantId);

        // Public-safe subset only — never maintenance_mode internals or tenant_id.
        return $this->successResponse([
            'guest_checkout_enabled' => (bool) $settings->guest_checkout_enabled,
            'announcement_bar' => [
                'enabled' => (bool) $settings->announcement_bar_enabled,
                'text' => $settings->announcement_bar_text,
                'url' => $settings->announcement_bar_url,
            ],
            'branding' => [
                'logo_url' => $settings->logo_url,
                'favicon_url' => $settings->favicon_url,
            ],
            ...$this->publishedDesign($tenantId),
            'social_links' => $settings->social_links,
            'footer_copyright_text' => $settings->footer_copyright_text,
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
            'new_purchases_available' => $entitlements->canStartSales($tenantId),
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

    protected function locale(Request $request): string
    {
        return (string) ($request->header('Accept-Language') ?? $request->query('locale', 'en'));
    }

    protected function currencyId(Request $request): int
    {
        return (int) $request->integer('currency_id', 0);
    }
}
