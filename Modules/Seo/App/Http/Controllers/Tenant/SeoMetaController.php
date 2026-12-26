<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Controllers\Tenant;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Seo\App\Contracts\SeoServiceInterface;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Seo\App\Http\Requests\Tenant\SeoMeta\ListMetaEntitiesRequest;
use Modules\Seo\App\Http\Requests\Tenant\SeoMeta\ShowSeoMetaRequest;
use Modules\Seo\App\Http\Requests\Tenant\SeoMeta\UpdateSeoMetaRequest;
use Modules\Seo\App\Http\Resources\Tenant\Seo\SeoEntityOptionCollection;
use Modules\Seo\App\Http\Resources\Tenant\Seo\SeoMetaResource;

/** Tenant-admin editing and preview of localized entity metadata. */
class SeoMetaController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly SeoServiceInterface $seoService,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:seo.meta.manage');
    }

    public function entities(ListMetaEntitiesRequest $request): JsonResponse
    {
        $options = $this->seoService->listMetaEntities(
            $request->entityType(),
            $request->tenantId(),
            trim((string) $request->validated('search')),
            min(1000, (int) $request->validated('per_page', 100)),
        );

        return $this->successResponse(new SeoEntityOptionCollection($options));
    }

    public function show(ShowSeoMetaRequest $request, string $entityType, int $entityId): JsonResponse
    {
        return $this->successResponse(
            $this->resource($request->entityType(), $entityId, $request->tenantId(), $request->selectedLocale()),
            __('seo::app.meta.retrieved'),
        );
    }

    public function update(UpdateSeoMetaRequest $request, string $entityType, int $entityId): JsonResponse
    {
        $type = $request->entityType();
        $tenantId = $request->tenantId();
        $locale = $request->selectedLocale();
        $this->seoService->updateMeta(
            $type,
            $entityId,
            $tenantId,
            $request->safe()->except('locale'),
            $request->validated('locale'),
        );

        return $this->successResponse(
            $this->resource($type, $entityId, $tenantId, $locale),
            __('seo::app.meta.updated'),
        );
    }

    private function resource(SeoEntityType $type, int $entityId, int $tenantId, string $locale): SeoMetaResource
    {
        return new SeoMetaResource($this->seoService->previewMeta($type, $entityId, $tenantId, $locale));
    }
}
