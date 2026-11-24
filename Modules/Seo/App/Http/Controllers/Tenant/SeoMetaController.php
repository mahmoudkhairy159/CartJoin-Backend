<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Product\App\Models\Product;
use Modules\Seo\App\Contracts\SeoServiceInterface;
use Modules\Seo\App\Contracts\SeoStructuredDataServiceInterface;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Seo\App\Exceptions\SeoValidationException;
use Modules\Seo\App\Http\Requests\Tenant\SeoMeta\UpdateSeoMetaRequest;
use Modules\Seo\App\Http\Resources\Tenant\Seo\SeoEntityOptionCollection;
use Modules\Seo\App\Http\Resources\Tenant\Seo\SeoMetaResource;
use Modules\Seo\App\Support\StorefrontSeoUrls;

/** Tenant-admin editing and preview of localized entity metadata. */
class SeoMetaController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly SeoServiceInterface $seoService,
        protected readonly SeoStructuredDataServiceInterface $structuredData,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:seo.meta.manage');
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function entities(Request $request, string $entityType): JsonResponse
    {
        $search = $request->query('search');
        $options = $this->seoService->listMetaEntities(
            $this->resolveEntityType($entityType),
            $this->resolvedTenantId(),
            is_string($search) ? trim($search) : '',
            min(1000, max(1, $request->integer('per_page', 100))),
        );

        return $this->successResponse(new SeoEntityOptionCollection($options));
    }

    public function show(Request $request, string $entityType, int $entityId): JsonResponse
    {
        $type = $this->resolveEntityType($entityType);
        $tenantId = $this->resolvedTenantId();
        $this->requireMetaEntity($type, $entityId, $tenantId);

        return $this->successResponse(
            $this->resource($type, $entityId, $tenantId, $this->locale($request)),
            __('seo::app.meta.retrieved'),
        );
    }

    public function update(UpdateSeoMetaRequest $request, string $entityType, int $entityId): JsonResponse
    {
        $type = $this->resolveEntityType($entityType);
        $tenantId = $this->resolvedTenantId();
        $this->requireMetaEntity($type, $entityId, $tenantId);

        $locale = $this->locale($request);
        $this->seoService->updateMeta(
            $type,
            $entityId,
            $tenantId,
            $request->validated(),
            $request->query->has('locale') ? $locale : null,
        );

        return $this->successResponse(
            $this->resource($type, $entityId, $tenantId, $locale),
            __('seo::app.meta.updated'),
        );
    }

    private function locale(Request $request): string
    {
        $locale = $request->query('locale', app()->getLocale());
        if (! in_array($locale, StorefrontSeoUrls::LOCALES, true)) {
            throw new SeoValidationException(__('seo::app.errors.invalid-locale'), 'invalid_locale');
        }

        return $locale;
    }

    private function resource(SeoEntityType $type, int $entityId, int $tenantId, string $locale): SeoMetaResource
    {
        return new SeoMetaResource($this->seoService->getMeta($type, $entityId, $tenantId, $locale, includePublicUrl: true) + [
            'entity_type' => $type->slug(),
            'entity_id' => $entityId,
            'json_ld' => $this->buildJsonLd($type, $entityId, $tenantId, $locale),
        ]);
    }

    protected function resolveEntityType(string $slug): SeoEntityType
    {
        $type = SeoEntityType::fromSlug($slug);

        if ($type === null) {
            abort(404, __('seo::app.errors.invalid-entity-type'));
        }

        return $type;
    }

    private function requireMetaEntity(SeoEntityType $type, int $entityId, int $tenantId): void
    {
        abort_unless($this->seoService->hasMetaEntity($type, $entityId, $tenantId), 404, __('basemodule::app.not-found'));
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function buildJsonLd(SeoEntityType $type, int $entityId, int $tenantId, string $locale): ?array
    {
        return match ($type) {
            SeoEntityType::PRODUCT => $this->productJsonLd($entityId, $tenantId, $locale),
            default => null,
        };
    }

    protected function productJsonLd(int $entityId, int $tenantId, string $locale): ?array
    {
        $product = Product::where('id', $entityId)
            ->where('tenant_id', $tenantId)
            ->with('variants')
            ->first();

        return $product !== null ? $this->structuredData->forProductJsonLd($product, locale: $locale) : null;
    }
}
