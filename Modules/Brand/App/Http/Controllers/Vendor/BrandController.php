<?php

declare(strict_types=1);

namespace Modules\Brand\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Modules\Brand\App\Contracts\BrandServiceInterface;
use Modules\Brand\App\Http\Requests\Vendor\ListBrandsRequest;
use Modules\Brand\App\resources\Vendor\Brand\BrandCollection;
use Modules\Brand\App\resources\Vendor\Brand\BrandResource;

class BrandController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected BrandServiceInterface $brandService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
    }

    /**
     * Lazily resolve the tenant_id from the middleware-merged request value.
     *
     * The shared ResolveVendorTenantMiddleware (from Modules/Vendor) reads
     * X-Tenant-ID, validates an approved tenant_vendors row, and merges
     * the resolved tenant_id into the request via $request->merge().
     * We read it here, never in the constructor — Laravel instantiates
     * controllers once for middleware gathering before the pipeline runs,
     * so a constructor-captured value would always be null. (See the
     * 030-vendor-audit post-merge review for the identical bug.)
     */
    protected function tenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    public function index(ListBrandsRequest $request): JsonResponse
    {
        try {
            $tenantId = $this->tenantId();

            if ($tenantId === null) {
                return $this->errorResponse([], __('basemodule::app.not-found'), 404);
            }

            $data = $this->brandService->getAll(
                [
                    'isActive' => 1,
                    'tenantId' => $tenantId,
                    'search' => $request->validated('search'),
                ],
                with: ['translations'],
                selected: ['id', 'tenant_id', 'image', 'website_url', 'sort_order', 'is_active'],
                sortBy: 'sort_order',
                sortDirection: 'asc',
                perPage: (int) $request->validated('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new BrandCollection($data));
        } catch (\Exception $e) {
            Log::error('Brand vendor index error: '.$e->getMessage());

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $brand = $this->brandService->findOneById($id, with: ['translations']);

            $tenantId = $this->tenantId();

            if ($tenantId === null || ! $brand->is_active || (int) $brand->tenant_id !== $tenantId) {
                return $this->errorResponse([], __('brand::app.brands.not-found'), 404);
            }

            return $this->successResponse(new BrandResource($brand));
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse([], __('brand::app.brands.not-found'), 404);
        } catch (\Exception $e) {
            Log::error('Brand vendor show error: '.$e->getMessage());

            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
