<?php

declare(strict_types=1);

namespace Modules\Seo\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Seo\App\Contracts\SeoServiceInterface;
use Modules\Seo\App\Enums\SeoRedirectType;
use Modules\Seo\App\Http\Requests\Tenant\ListRedirectsRequest;
use Modules\Seo\App\Http\Requests\Tenant\SeoRedirect\StoreSeoRedirectRequest;
use Modules\Seo\App\Http\Requests\Tenant\SeoRedirect\UpdateSeoRedirectRequest;
use Modules\Seo\App\Http\Resources\Tenant\Seo\SeoRedirectCollection;
use Modules\Seo\App\Http\Resources\Tenant\Seo\SeoRedirectResource;
use Modules\Seo\App\Models\SeoRedirect;

/**
 * Tenant-admin redirect management (REQ-072-001). Chain collapse and loop
 * prevention run in the service on every write.
 */
class SeoRedirectController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly SeoServiceInterface $seoService,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:seo.redirects.manage');
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function index(ListRedirectsRequest $request): JsonResponse
    {
        $paginator = $this->seoService->listRedirects(
            $this->resolvedTenantId(),
            $request->filters(),
            (int) $request->validated('per_page', 15),
        );

        return $this->successResponse(
            new SeoRedirectCollection($paginator),
            __('seo::app.redirects.list-retrieved'),
        );
    }

    public function store(StoreSeoRedirectRequest $request): JsonResponse
    {
        $redirect = $this->seoService->createRedirect(
            [
                'from_path' => $request->input('from_path'),
                'to_path' => $request->input('to_path'),
                'target_product_id' => $request->input('target_product_id'),
                'type' => SeoRedirectType::from((int) $request->input('type')),
                'is_active' => (bool) $request->input('is_active', true),
            ],
            $this->resolvedTenantId(),
        );

        return $this->successResponse(
            new SeoRedirectResource($redirect),
            __('seo::app.redirects.created'),
            201,
        );
    }

    public function update(UpdateSeoRedirectRequest $request, int $redirect): JsonResponse
    {
        $found = $this->findOr404($redirect);

        $data = $request->only(['from_path', 'to_path', 'target_product_id', 'is_active']);
        if ($request->has('type')) {
            $data['type'] = SeoRedirectType::from((int) $request->input('type'));
        }

        $updated = $this->seoService->updateRedirect($found, $data);

        return $this->successResponse(
            new SeoRedirectResource($updated),
            __('seo::app.redirects.updated'),
        );
    }

    public function destroy(int $redirect): JsonResponse
    {
        $found = $this->findOr404($redirect);

        $this->seoService->deleteRedirect($found);

        return $this->messageResponse(__('seo::app.redirects.deleted'), true, 200);
    }

    protected function findOr404(int $redirectId): SeoRedirect
    {
        $found = $this->seoService->findRedirect($this->resolvedTenantId(), $redirectId);

        if ($found === null) {
            abort(404, __('seo::app.errors.not-found'));
        }

        return $found;
    }
}
