<?php

declare(strict_types=1);

namespace Modules\Category\App\Http\Controllers\Admin;

use App\Support\AdminDropdown;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Category\App\Contracts\CategoryServiceInterface;
use Modules\Category\App\Http\Requests\Admin\ExportCategoriesRequest;
use Modules\Category\App\Http\Requests\Admin\Category\CategoryTreeRequest;
use Modules\Category\App\Http\Requests\Admin\Category\StoreCategoryRequest;
use Modules\Category\App\Http\Requests\Admin\Category\UpdateCategoryRequest;
use Modules\Category\App\resources\Admin\Category\CategoryCollection;
use Modules\Category\App\resources\Admin\Category\CategoryDropdownCollection;
use Modules\Category\App\resources\Admin\Category\CategoryResource;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CategoryController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected CategoryServiceInterface $categoryService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:categories.show'])->only(['index', 'show', 'listDropdown', 'tree']);
        $this->middleware(['permission:categories.create'])->only(['store']);
        $this->middleware(['permission:categories.update'])->only(['update', 'toggleIsActive']);
        $this->middleware(['permission:categories.destroy'])->only(['destroy']);
        $this->middleware(['permission:categories.export'])->only(['exportCategories']);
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

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'isActive', 'tenantId', 'parentId', 'dateRange', 'excludeSubtreeId']);
    }

    protected function indexWith(): array
    {
        return ['translations', 'parent'];
    }

    protected function indexSelected(): array
    {
        return ['id', 'tenant_id', 'parent_id', 'image', 'icon', 'sort_order', 'is_active', 'created_at'];
    }

    protected function showWith(): array
    {
        return ['translations', 'parent', 'tenant'];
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

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown(): JsonResponse
    {
        try {
            $filters = request()->only(['search', 'isActive', 'tenantId', 'parentId', 'excludeSubtreeId']);
            $data = $this->categoryService->listForDropdown(
                $filters,
                AdminDropdown::perPageFromRequestDefault(10),
            );

            return $this->successResponse(new CategoryDropdownCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateCategoryRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->handleDestroy($id);
    }

    public function toggleIsActive(int $id): JsonResponse
    {
        try {
            $this->categoryService->toggleIsActive($id);

            return $this->messageResponse(
                __('category::app.categories.is-active-updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    /**
     * Read one level of a tenant's category tree.
     */
    public function tree(CategoryTreeRequest $request): JsonResponse
    {
        try {
            $tree = $this->categoryService->getTree(
                $request->tenantId(),
                activeOnly: false,
                parentId: $request->integer('parent_id') ?: null,
                perPage: $request->integer('per_page', 20),
            );

            return $this->successResponse(CategoryResource::collection($tree));
        } catch (ModelNotFoundException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function exportCategories(ExportCategoriesRequest $request): JsonResponse|BinaryFileResponse
    {
        return $this->handleExport($request->validated());
    }
}
