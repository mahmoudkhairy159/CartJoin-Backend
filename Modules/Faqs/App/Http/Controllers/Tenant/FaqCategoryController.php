<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantResourceIndexRequest;
use Modules\Faqs\App\Contracts\FaqCategoryServiceInterface;
use Modules\Faqs\App\Http\Requests\Tenant\FaqCategory\StoreFaqCategoryRequest;
use Modules\Faqs\App\Http\Requests\SetFaqPublicationRequest;
use Modules\Faqs\App\Http\Requests\Tenant\FaqCategory\UpdateFaqCategoryRequest;
use Modules\Faqs\App\resources\Tenant\FaqCategory\FaqCategoryCollection;
use Modules\Faqs\App\resources\Tenant\FaqCategory\FaqCategoryResource;

class FaqCategoryController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected FaqCategoryServiceInterface $faqCategoryService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:faq-categories.show'])->only(['index', 'show', 'listDropdown']);
        $this->middleware(['tenantPermission:faq-categories.create'])->only(['store']);
        $this->middleware(['tenantPermission:faq-categories.update'])->only(['update', 'toggleIsActive', 'setPublication']);
        $this->middleware(['tenantPermission:faq-categories.destroy'])->only(['destroy']);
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

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public const INDEX_FILTERS = ['search', 'isActive', 'dateRange'];

    protected function indexFilters(Request $request): array
    {
        return array_merge(
            parent::indexFilters($request),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return ['translations'];
    }

    protected function indexWithCount(): array
    {
        return ['faqs'];
    }

    protected function showWith(): array
    {
        return ['translations'];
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

    /**
     * Verify the record belongs to the authenticated tenant.
     * Uses the repository-scoped lookup so the tenant filter is structural
     * at the SQL level — a wrong tenant is indistinguishable from not-found.
     */
    protected function requireTenantOwnership(int $id): void
    {
        $this->faqCategoryService->findOneByIdForTenant($id, $this->resolvedTenantId());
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

    public function store(StoreFaqCategoryRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function update(UpdateFaqCategoryRequest $request, int $id): JsonResponse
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

    public function toggleIsActive(int $id): JsonResponse
    {
        try {
            $tenantId = $this->resolvedTenantId();
            $this->faqCategoryService->toggleIsActive($id, $tenantId);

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
            $tenantId = $this->resolvedTenantId();
            $category = $this->faqCategoryService->setPublication($id, $tenantId, (bool) $request->validated('is_active'));

            return $this->successResponse(['id' => $category->id, 'is_active' => (int) $category->is_active]);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
