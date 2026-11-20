<?php

declare(strict_types=1);

namespace Modules\Category\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Category\App\Contracts\CategoryServiceInterface;
use Modules\Category\App\resources\User\Category\CategoryCollection;
use Modules\Category\App\resources\User\Category\CategoryResource;

class CategoryController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected CategoryServiceInterface $categoryService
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

    public function index(Request $request): JsonResponse
    {
        try {
            $filters = array_merge(
                $request->only(['search', 'parentId']),
                ['isActive' => 1, 'tenantId' => $this->resolvedTenantId()],
            );

            $data = $this->categoryService->getAll(
                $filters,
                with: ['translations'],
                selected: ['id', 'parent_id', 'image', 'icon', 'sort_order', 'is_active'],
                perPage: (int) $request->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new CategoryCollection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $tenantId = $this->resolvedTenantId();
            $category = $this->categoryService->findOneByIdForTenant($id, $tenantId, with: ['translations']);

            // User surface: inactive categories remain invisible (404).
            if (! $category->is_active) {
                return $this->errorResponse([], __('category::app.categories.not-found'), 404);
            }

            return $this->successResponse(new CategoryResource($category));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('category::app.categories.not-found'), 404);
        }
    }

    /**
     * Nested category tree for the authenticated customer's tenant storefront navigation.
     */
    public function tree(): JsonResponse
    {
        try {
            $tree = $this->categoryService->getTree(
                $this->resolvedTenantId(),
                activeOnly: true,
                parentId: request()->integer('parent_id') ?: null,
                perPage: request()->integer('per_page', 20),
            );

            return $this->successResponse(CategoryResource::collection($tree));
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
