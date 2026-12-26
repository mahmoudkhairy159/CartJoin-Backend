<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Faqs\App\Contracts\FaqServiceInterface;
use Modules\Faqs\App\Http\Requests\Admin\ExportFaqsRequest;
use Modules\Faqs\App\Http\Requests\Admin\Faq\ReorderFaqsRequest;
use Modules\Faqs\App\Http\Requests\Admin\Faq\StoreFaqRequest;
use Modules\Faqs\App\Http\Requests\SetFaqPublicationRequest;
use Modules\Faqs\App\Http\Requests\Admin\Faq\UpdateFaqRequest;
use Modules\Faqs\App\resources\Admin\Faq\FaqCollection;
use Modules\Faqs\App\resources\Admin\Faq\FaqResource;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FaqController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected FaqServiceInterface $faqService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:faqs.show'])->only(['index', 'show']);
        $this->middleware(['permission:faqs.create'])->only(['store']);
        $this->middleware(['permission:faqs.update'])->only(['update', 'toggleIsActive', 'setPublication', 'reorder']);
        $this->middleware(['permission:faqs.destroy'])->only(['destroy']);
        $this->middleware(['permission:faqs.export'])->only(['exportFaqs']);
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

    protected function indexFilters(Request $request): array
    {
        // Admin is global — allow client-supplied tenantId, categoryId, isActive, search.
        return $request->only(['search', 'isActive', 'tenantId', 'faqCategoryId', 'dateRange']);
    }

    /**
     * `sort_order` is what the reorder endpoint writes — without it on this
     * allowlist the list can only ever come back in `created_at` order and a
     * reorder has no visible effect. `question` is translated; the repository
     * sorts it through a correlated translations subquery.
     *
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'sort_order',
            'is_active',
            'faq_category_id',
            'question',
        ];
    }

    protected function indexWith(): array
    {
        // `tenant` backs the owning-tenant column on the cross-tenant admin list.
        return ['translations', 'faqCategory.translations', 'tenant'];
    }

    protected function indexWithCount(): array
    {
        return [];
    }

    protected function showWith(): array
    {
        return ['translations', 'faqCategory.translations', 'tenant'];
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

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StoreFaqRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateFaqRequest $request, int $id): JsonResponse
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
            $faq = $this->faqService->findOneById($id);
            $this->faqService->toggleIsActive($id, (int) $faq->tenant_id);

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
            $tenantId = (int) $this->faqService->findOneById($id)->tenant_id;
            $faq = $this->faqService->setPublication($id, $tenantId, (bool) $request->validated('is_active'));

            return $this->successResponse(['id' => $faq->id, 'is_active' => (int) $faq->is_active]);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function reorder(ReorderFaqsRequest $request): JsonResponse
    {
        try {
            $orderedIds = $request->input('ids');
            $faq = $this->faqService->findOneById((int) $orderedIds[0]);
            $this->faqService->reorder($orderedIds, (int) $faq->tenant_id);

            return $this->messageResponse(
                __('faqs::app.faqs.reordered-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function exportFaqs(ExportFaqsRequest $request): JsonResponse|BinaryFileResponse
    {
        return $this->handleExport($request->validated());
    }
}
