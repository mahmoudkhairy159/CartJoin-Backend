<?php

declare(strict_types=1);

namespace Modules\Category\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Category\App\Contracts\CategoryServiceInterface;
use Modules\Category\App\Http\Requests\CategoryTreeQueryRequest;
use Modules\Category\App\Http\Requests\ListCategoriesRequest;
use Modules\Category\App\resources\Vendor\Category\CategoryCollection;
use Modules\Category\App\resources\Vendor\Category\CategoryResource;

class CategoryController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected CategoryServiceInterface $categoryService,
        private readonly TenantContextInterface $tenantContext,
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
    }

    /**
     * Resolve the vendor admin's tenant_id from the active guard.
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = $this->tenantContext->id();

        abort_if($tenantId === null, 404);

        return (int) $tenantId;
    }

    public function index(ListCategoriesRequest $request): JsonResponse
    {
        try {
            $filters = array_merge(
                $request->filters(),
                ['isActive' => 1, 'tenantId' => $this->resolvedTenantId()],
            );

            $data = $this->categoryService->getAll(
                $filters,
                with: ['translations', 'parent.translations'],
                selected: ['id', 'parent_id', 'image', 'icon', 'sort_order', 'is_active'],
                perPage: (int) $request->validated('per_page', config('app.pagination.per_page'))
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
            $category = $this->categoryService->findOneByIdForTenant($id, $tenantId, with: ['translations', 'parent.translations']);

            // Vendor surface: inactive categories remain invisible (404).
            if (! $category->is_active) {
                return $this->errorResponse([], __('category::app.categories.not-found'), 404);
            }

            return $this->successResponse(new CategoryResource($category));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('category::app.categories.not-found'), 404);
        }
    }

    public function tree(CategoryTreeQueryRequest $request): JsonResponse
    {
        try {
            $tree = $this->categoryService->getTree(
                $this->resolvedTenantId(),
                activeOnly: true,
                parentId: $request->parentId(),
                perPage: (int) $request->validated('per_page', 20),
            );

            return $this->successResponse(CategoryResource::collection($tree));
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }
}
