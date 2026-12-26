<?php

declare(strict_types=1);

namespace Modules\Category\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantResourceIndexRequest;
use Modules\Category\App\Contracts\CategoryServiceInterface;
use Modules\Category\App\Http\Requests\CategoryTreeQueryRequest;
use Modules\Category\App\Http\Requests\Tenant\Category\StoreCategoryRequest;
use Modules\Category\App\Http\Requests\Tenant\Category\UpdateCategoryRequest;
use Modules\Category\App\resources\Tenant\Category\CategoryCollection;
use Modules\Category\App\resources\Tenant\Category\CategoryDropdownCollection;
use Modules\Category\App\resources\Tenant\Category\CategoryResource;

class CategoryController extends BaseController
{
    protected string $guard;

    public function __construct(
        protected CategoryServiceInterface $categoryService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:categories.show'])->only(['index', 'show', 'listDropdown', 'tree']);
        $this->middleware(['tenantPermission:categories.create'])->only(['store']);
        $this->middleware(['tenantPermission:categories.update'])->only(['update', 'toggleIsActive']);
        $this->middleware(['tenantPermission:categories.destroy'])->only(['destroy']);
    }

    protected function getService(): CategoryServiceInterface
    {
        return $this->categoryService;
    }

    protected function resourceClass(): string
    {
        return CategoryResource::class;
    }

    protected function collectionClass(): string
    {
        return CategoryCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'sort_order',
            'is_active',
        ];
    }

    public const INDEX_FILTERS = ['search', 'isActive', 'parentId', 'dateRange', 'excludeSubtreeId'];

    protected function indexFilters(Request $request): array
    {
        // Force tenant scoping from the authenticated user — never the request body.
        return array_merge(
            parent::indexFilters($request),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return ['translations', 'parent'];
    }

    protected function indexSelected(): array
    {
        return ['id', 'parent_id', 'image', 'icon', 'sort_order', 'is_active', 'created_at'];
    }

    protected function showWith(): array
    {
        return ['translations', 'parent'];
    }

    protected function createdMessage(): string
    {
        return __('category::app.categories.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('category::app.categories.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('category::app.categories.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('category::app.categories.not-found');
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    /**
     * Ensure the given category belongs to the authenticated tenant.
     * Cross-tenant access returns 404 (not 403) per the constitution.
     *
     * Uses the repository-scoped lookup so the tenant filter is structural,
     * not an ad hoc per-controller comparison.
     */
    protected function requireTenantOwnership(int $id): void
    {
        $this->categoryService->findOneByIdForTenant($id, $this->resolvedTenantId());

        // If firstOrFail() didn't throw, the category belongs to this tenant.
    }

    public function index(TenantResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleShow($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function update(UpdateCategoryRequest $request, int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleUpdate($request, $id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleDestroy($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function listDropdown(TenantResourceIndexRequest $request): JsonResponse
    {
        try {
            $filters = array_merge(
                $request->safe()->only(['search', 'isActive', 'parentId', 'excludeSubtreeId']),
                ['tenantId' => $this->resolvedTenantId()],
            );
            $data = $this->categoryService->listForDropdown(
                $filters,
                ApiPagination::limit($request->validated('per_page'), 10),
            );

            return $this->successResponse(new CategoryDropdownCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function toggleIsActive(int $id): JsonResponse
    {
        try {
            $tenantId = $this->resolvedTenantId();
            $this->categoryService->findOneByIdForTenant($id, $tenantId);
            $this->categoryService->toggleIsActive($id, $tenantId);

            return $this->messageResponse(
                __('category::app.categories.is-active-updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function tree(CategoryTreeQueryRequest $request): JsonResponse
    {
        try {
            $tree = $this->categoryService->getTree(
                $this->resolvedTenantId(),
                activeOnly: false,
                parentId: $request->parentId(),
                perPage: (int) $request->validated('per_page', 20),
            );

            return $this->successResponse(CategoryResource::collection($tree));
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }
}
