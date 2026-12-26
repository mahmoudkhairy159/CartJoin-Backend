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
use Modules\Faqs\App\Contracts\FaqServiceInterface;
use Modules\Faqs\App\Http\Requests\Tenant\Faq\ReorderFaqsRequest;
use Modules\Faqs\App\Http\Requests\Tenant\Faq\StoreFaqRequest;
use Modules\Faqs\App\Http\Requests\SetFaqPublicationRequest;
use Modules\Faqs\App\Http\Requests\Tenant\Faq\UpdateFaqRequest;
use Modules\Faqs\App\resources\Tenant\Faq\FaqCollection;
use Modules\Faqs\App\resources\Tenant\Faq\FaqResource;

class FaqController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected FaqServiceInterface $faqService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:faqs.show'])->only(['index', 'show']);
        $this->middleware(['tenantPermission:faqs.create'])->only(['store']);
        $this->middleware(['tenantPermission:faqs.update'])->only(['update', 'toggleIsActive', 'setPublication', 'reorder']);
        $this->middleware(['tenantPermission:faqs.destroy'])->only(['destroy']);
    }

    protected function getService(): FaqServiceInterface
    {
        return $this->faqService;
    }

    protected function resourceClass(): string
    {
        return FaqResource::class;
    }

    protected function collectionClass(): string
    {
        return FaqCollection::class;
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
            'faq_category_id',
        ];
    }

    /**
     * Resolve the authenticated tenant's ID from the active guard.
     * Called within action methods — after auth middleware has run.
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public const INDEX_FILTERS = ['search', 'isActive', 'faqCategoryId', 'dateRange'];

    /**
     * Force-scope every list to the authenticated tenant (Principle I).
     */
    protected function indexFilters(Request $request): array
    {
        return array_merge(
            parent::indexFilters($request),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return ['translations', 'faqCategory.translations'];
    }

    protected function showWith(): array
    {
        return ['translations', 'faqCategory.translations'];
    }

    protected function createdMessage(): string
    {
        return __('faqs::app.faqs.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('faqs::app.faqs.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('faqs::app.faqs.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('faqs::app.faqs.not-found');
    }

    /**
     * Verify the record belongs to the authenticated tenant.
     * Uses the repository-scoped lookup so the tenant filter is structural
     * at the SQL level — a wrong tenant is indistinguishable from not-found.
     */
    protected function requireTenantOwnership(int $id): void
    {
        $this->faqService->findOneByIdForTenant($id, $this->resolvedTenantId());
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

    public function store(StoreFaqRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function update(UpdateFaqRequest $request, int $id): JsonResponse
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
            $this->faqService->toggleIsActive($id, $tenantId);

            return $this->messageResponse(
                __('faqs::app.faqs.is-active-updated-successfully'),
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
            $faq = $this->faqService->setPublication($id, $tenantId, (bool) $request->validated('is_active'));

            return $this->successResponse(['id' => $faq->id, 'is_active' => (int) $faq->is_active]);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function reorder(ReorderFaqsRequest $request): JsonResponse
    {
        try {
            $tenantId = $this->resolvedTenantId();
            $ids = $request->input('ids');

            $this->faqService->reorder($ids, $tenantId);

            return $this->messageResponse(
                __('faqs::app.faqs.reordered-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
