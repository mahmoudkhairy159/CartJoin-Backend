<?php

declare(strict_types=1);

namespace Modules\Brand\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Http\Controllers\Controller;
use App\Support\ApiPagination;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Brand\App\Contracts\BrandServiceInterface;
use Modules\Brand\App\Http\Requests\User\ListBrandsRequest;
use Modules\Brand\App\resources\User\Brand\BrandCollection;
use Modules\Brand\App\resources\User\Brand\BrandResource;

class BrandController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected BrandServiceInterface $brandService
    ) {
        $this->guard = 'user-api';

        Auth::setDefaultDriver($this->guard);
        // No auth middleware — storefront browsing is public (guests allowed),
        // matching the Storefront module's contract. The guard stays the
        // default driver so authenticated calls still resolve their tenant.

    }

    /**
     * Resolve the customer's tenant_id from the active guard.
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function index(ListBrandsRequest $request): JsonResponse
    {
        try {
            $filters = ['isActive' => 1, 'tenantId' => $this->resolvedTenantId()];
            $initial = $request->validated('name_initial');
            $search = $request->validated('search');
            if ($initial !== null) {
                $filters['nameInitial'] = $initial;
            }
            if ($search !== null && $search !== '') {
                $filters['search'] = $search;
            }

            $data = $this->brandService->getAll(
                $filters,
                with: ['translations'],
                selected: ['id', 'tenant_id', 'image', 'website_url', 'sort_order', 'is_active'],
                sortBy: $request->validated('sort') === 'name' ? 'name' : 'sort_order',
                sortDirection: 'asc',
                perPage: ApiPagination::limit($request->validated('per_page')),
            );

            return $this->successResponse(new BrandCollection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $brand = $this->brandService->findOneById($id, with: ['translations']);

            if (! $brand->is_active || (int) $brand->tenant_id !== $this->resolvedTenantId()) {
                return $this->errorResponse([], __('brand::app.brands.not-found'), 404);
            }

            return $this->successResponse(new BrandResource($brand));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('brand::app.brands.not-found'), 404);
        }
    }
}
