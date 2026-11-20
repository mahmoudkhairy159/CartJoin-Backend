<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Controllers\Tenant;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Cms\App\Contracts\ContentBlockServiceInterface;
use Modules\Cms\App\Http\Requests\Tenant\ContentBlock\StoreContentBlockRequest;
use Modules\Cms\App\Http\Requests\Tenant\ContentBlock\UpdateContentBlockRequest;
use Modules\Cms\App\resources\Tenant\ContentBlock\ContentBlockCollection;
use Modules\Cms\App\resources\Tenant\ContentBlock\ContentBlockResource;
use Modules\Cms\App\Services\ContentBlockService;
use Modules\Cms\App\Traits\HandlesEditorialWrites;
use Modules\Cms\App\Traits\TenantGuarded;

/**
 * Tenant Admin CRUD over the tenant's reusable content blocks (REQ-043-002).
 */
class ContentBlockController extends BaseController
{
    use HandlesEditorialWrites;
    use TenantGuarded;

    protected string $guard;

    protected array $_config;

    public function __construct(
        protected ContentBlockServiceInterface $contentBlockService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:content-blocks.show'])->only(['index', 'show', 'revisions', 'journal', 'previewList']);
        $this->middleware(['tenantPermission:content-blocks.create'])->only(['store']);
        $this->middleware(['tenantPermission:content-blocks.update'])
            ->only(['update', 'toggleIsActive', 'publish', 'restore', 'updateJournal']);
        $this->middleware(['tenantPermission:content-blocks.destroy'])->only(['destroy']);
    }

    protected function getService(): ContentBlockServiceInterface
    {
        return $this->contentBlockService;
    }

    protected function resourceClass(): string
    {
        return ContentBlockResource::class;
    }

    protected function collectionClass(): string
    {
        return ContentBlockCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'type',
            'is_active',
        ];
    }

    protected function indexFilters(Request $request): array
    {
        return array_merge(
            $request->only(['search', 'type', 'isActive', 'dateRange']),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return ContentBlockService::DEFAULT_RELATIONS;
    }

    protected function showWith(): array
    {
        return ContentBlockService::DEFAULT_RELATIONS;
    }

    protected function createdMessage(): string
    {
        return __('cms::app.content-blocks.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('cms::app.content-blocks.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('cms::app.content-blocks.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('cms::app.content-blocks.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->handleShow($id);
    }

    public function store(StoreContentBlockRequest $request): JsonResponse
    {
        return $this->editorialResponse(fn () => $this->contentBlockService->createOne($request->validated()), $this->createdMessage(), 201);
    }

    public function update(UpdateContentBlockRequest $request, int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->editorialResponse(
            fn () => $this->contentBlockService->updateOne($request->validated(), $id),
            $this->updatedMessage(),
        );
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->editorialResponse(
            fn () => $this->contentBlockService->deleteOne($id),
            $this->deletedMessage(),
        );
    }

    public function toggleIsActive(int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->editorialResponse(
            fn () => $this->contentBlockService->toggleIsActive($id),
            __('cms::app.content-blocks.is-active-updated-successfully'),
        );
    }

    public function publish(Request $request, int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->editorialResponse(function () use ($request, $id): void {
            $request->validate(['revision' => ['required', 'integer', 'min:0']]);
            $this->contentBlockService->publish($id, $request->integer('revision'));
        }, $this->updatedMessage());
    }

    public function revisions(int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->successResponse($this->contentBlockService->revisions($id));
    }

    public function restore(Request $request, int $id, int $revisionId): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->editorialResponse(function () use ($request, $id, $revisionId): void {
            $request->validate(['revision' => ['required', 'integer', 'min:0']]);
            $this->contentBlockService->restoreRevision($id, $revisionId, $request->integer('revision'));
        }, $this->updatedMessage());
    }

    public function journal(): JsonResponse
    {
        return $this->successResponse(['blocks' => $this->contentBlockService->journalPlacements($this->resolvedTenantId())]);
    }

    public function previewList(Request $request): JsonResponse
    {
        try {
            $data = $request->validate([
                'ids' => ['sometimes', 'array', 'list', 'max:12'],
                'ids.*' => ['required', 'integer', 'distinct', 'min:1'],
                'locale' => ['sometimes', 'required', Rule::in(['en', 'ar'])],
            ]);
        } catch (ValidationException $error) {
            return $this->errorResponse($error->errors(), $error->getMessage(), 422);
        }
        app()->setLocale($data['locale'] ?? app()->getLocale());
        $placements = [];
        foreach ($data['ids'] ?? [] as $position => $id) {
            $placements[] = ['block_id' => (int) $id, 'sort_order' => $position];
        }

        return $this->successResponse(
            $this->contentBlockService->resolvePlacements($this->resolvedTenantId(), $placements),
        )->header('Cache-Control', 'private, no-store');
    }

    public function updateJournal(Request $request): JsonResponse
    {
        return $this->editorialResponse(function () use ($request): void {
            $data = $request->validate([
                'blocks' => ['present', 'array', 'list', 'max:12'],
                'blocks.*' => ['array:block_id,sort_order'],
                'blocks.*.block_id' => ['required', 'integer', 'distinct', 'min:1'],
                'blocks.*.sort_order' => ['sometimes', 'integer', 'min:0', 'max:99999'],
            ]);
            $this->contentBlockService->setJournalPlacements($this->resolvedTenantId(), $data['blocks']);
        }, $this->updatedMessage());
    }
}
