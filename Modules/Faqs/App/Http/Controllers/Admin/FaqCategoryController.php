<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Controllers\Admin;

use App\Support\AdminDropdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Faqs\App\Contracts\FaqCategoryServiceInterface;
use Modules\Faqs\App\Http\Requests\Admin\ExportFaqCategoriesRequest;
use Modules\Faqs\App\Http\Requests\Admin\FaqCategory\StoreFaqCategoryRequest;
use Modules\Faqs\App\Http\Requests\SetFaqPublicationRequest;
use Modules\Faqs\App\Http\Requests\Admin\FaqCategory\UpdateFaqCategoryRequest;
use Modules\Faqs\App\resources\Admin\FaqCategory\FaqCategoryCollection;
use Modules\Faqs\App\resources\Admin\FaqCategory\FaqCategoryDropdownCollection;
use Modules\Faqs\App\resources\Admin\FaqCategory\FaqCategoryResource;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FaqCategoryController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected FaqCategoryServiceInterface $faqCategoryService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:faq-categories.show'])->only(['index', 'show', 'listDropdown']);
        $this->middleware(['permission:faq-categories.create'])->only(['store']);
        $this->middleware(['permission:faq-categories.update'])->only(['update', 'toggleIsActive', 'setPublication']);
        $this->middleware(['permission:faq-categories.destroy'])->only(['destroy']);
        $this->middleware(['permission:faq-categories.export'])->only(['exportFaqCategories']);
    }

    protected function getService(): FaqCategoryServiceInterface
    {
        return $this->faqCategoryService;
    }

    protected function resourceClass(): string
    {
        return FaqCategoryResource::class;
    }

    protected function collectionClass(): string
    {
        return FaqCategoryCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'isActive', 'tenantId', 'dateRange']);
    }

    /**
     * `name` is translated and `faqs_count` comes from `indexWithCount()`; the
     * repository handles both shapes. Without `sort_order` the list can only
     * ever come back in `created_at` order.
     *
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'sort_order',
            'is_active',
            'faqs_count',
            'name',
        ];
    }

    protected function indexWith(): array
    {
        // `tenant` backs the owning-tenant column on the cross-tenant admin list.
        return ['translations', 'tenant'];
    }

    protected function indexWithCount(): array
    {
        return ['faqs'];
    }

    protected function showWith(): array
    {
        return ['translations', 'tenant'];
    }

    protected function createdMessage(): string
    {
        return __('faqs::app.faq-categories.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('faqs::app.faq-categories.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('faqs::app.faq-categories.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('faqs::app.faq-categories.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown(): JsonResponse
    {
        try {
            $filters = request()->only(['search', 'isActive', 'tenantId']);
            $data = $this->faqCategoryService->getAll(
                $filters,
                with: ['translations'],
                selected: ['id', 'is_active', 'sort_order', 'created_at'],
                perPage: AdminDropdown::perPageFromRequestDefault(10),
            );

            return $this->successResponse(new FaqCategoryDropdownCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreFaqCategoryRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateFaqCategoryRequest $request, int $id): JsonResponse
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
            $category = $this->faqCategoryService->findOneById($id);
            $this->faqCategoryService->toggleIsActive($id, (int) $category->tenant_id);

            return $this->messageResponse(
                __('faqs::app.faq-categories.is-active-updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function setPublication(SetFaqPublicationRequest $request, int $id): JsonResponse
    {
        try {
            $tenantId = (int) $this->faqCategoryService->findOneById($id)->tenant_id;
            $category = $this->faqCategoryService->setPublication($id, $tenantId, (bool) $request->validated('is_active'));

            return $this->successResponse(['id' => $category->id, 'is_active' => (int) $category->is_active]);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function exportFaqCategories(ExportFaqCategoriesRequest $request): JsonResponse|BinaryFileResponse
    {
        return $this->handleExport($request->validated());
    }
}
