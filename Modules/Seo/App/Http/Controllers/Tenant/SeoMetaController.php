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
use Modules\Seo\App\Http\Requests\Tenant\SeoMeta\UpdateSeoMetaRequest;
use Modules\Seo\App\Http\Resources\Tenant\Seo\SeoEntityOptionCollection;
use Modules\Seo\App\Http\Resources\Tenant\Seo\SeoMetaResource;

/**
 * Tenant-admin SEO meta management (REQ-072-005). Returns the complete
 * override-or-default block; upserts an override per
 * `(tenant_id, entity_type, entity_id)`.
 */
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

    public function show(string $entityType, int $entityId): JsonResponse
    {
        $type = $this->resolveEntityType($entityType);
        $tenantId = $this->resolvedTenantId();
        $this->requireMetaEntity($type, $entityId, $tenantId);

        $meta = $this->seoService->getMeta($type, $entityId, $tenantId);
        $meta['entity_type'] = $entityType;
        $meta['entity_id'] = $entityId;

        // Attach JSON-LD for entity types that have a builder.
        $jsonLd = $this->buildJsonLd($type, $entityId, $tenantId);
        if ($jsonLd !== null) {
            $meta['json_ld'] = $jsonLd;
        }

        return $this->successResponse(
            new SeoMetaResource($meta),
            __('seo::app.meta.retrieved'),
        );
    }

    public function update(UpdateSeoMetaRequest $request, string $entityType, int $entityId): JsonResponse
    {
        $type = $this->resolveEntityType($entityType);
        $tenantId = $this->resolvedTenantId();
        $this->requireMetaEntity($type, $entityId, $tenantId);

        $override = $this->seoService->updateMeta(
            $type,
            $entityId,
            $tenantId,
            $request->validated(),
        );

        return $this->successResponse(
            new SeoMetaResource([
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'title' => $override->title,
                'description' => $override->description,
                'keywords' => $override->keywords,
                'canonical_url' => $override->canonical_url,
                'og_image' => $override->og_image,
                'og_image_url' => $override->og_image_url,
                'noindex' => (bool) $override->noindex,
                'override_id' => $override->id,
            ]),
            __('seo::app.meta.updated'),
        );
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
    protected function buildJsonLd(SeoEntityType $type, int $entityId, int $tenantId): ?array
    {
        return match ($type) {
            SeoEntityType::PRODUCT => $this->productJsonLd($entityId, $tenantId),
            default => null,
        };
    }

    protected function productJsonLd(int $entityId, int $tenantId): ?array
    {
        $product = Product::where('id', $entityId)
            ->where('tenant_id', $tenantId)
            ->with('variants')
            ->first();

        return $product !== null ? $this->structuredData->forProductJsonLd($product) : null;
    }
}
