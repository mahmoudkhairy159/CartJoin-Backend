<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Controllers\Tenant;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantResourceIndexRequest;
use Modules\Cms\App\Contracts\CmsPageServiceInterface;
use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\Cms\App\Http\Requests\Tenant\CmsPage\CmsPageMediaRequest;
use Modules\Cms\App\Http\Requests\Tenant\CmsPage\CmsPageRevisionRequest;
use Modules\Cms\App\Http\Requests\Tenant\CmsPage\ScheduleCmsPageRequest;
use Modules\Cms\App\Http\Requests\Tenant\CmsPage\StoreCmsPageRequest;
use Modules\Cms\App\Http\Requests\Tenant\CmsPage\TransitionCmsPageStatusRequest;
use Modules\Cms\App\Http\Requests\Tenant\CmsPage\UpdateCmsPageRequest;
use Modules\Cms\App\resources\Tenant\CmsPage\CmsPageCollection;
use Modules\Cms\App\resources\Tenant\CmsPage\CmsPageResource;
use Modules\Cms\App\resources\User\CmsPage\CmsPageResource as PreviewResource;
use Modules\Cms\App\Services\CmsPageService;
use Modules\Cms\App\Traits\TenantGuarded;

/**
 * Tenant Admin CRUD and lifecycle control over the tenant's own CMS pages
 * (REQ-043-001).
 */
class CmsPageController extends BaseController
{
    use TenantGuarded;

    protected string $guard;

    protected array $_config;

    public function __construct(
        protected CmsPageServiceInterface $cmsPageService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:cms-pages.show'])->only(['index', 'show', 'preview', 'revisions', 'media']);
        $this->middleware(['tenantPermission:cms-pages.create'])->only(['store']);
        $this->middleware(['tenantPermission:cms-pages.update'])->only(['update', 'attachMedia', 'updateMedia', 'detachMedia', 'previewLink', 'restoreRevision']);
        $this->middleware(['tenantPermission:cms-pages.publish'])->only(['publish', 'archive', 'transition', 'schedule', 'cancelSchedule']);
        $this->middleware(['tenantPermission:cms-pages.destroy'])->only(['destroy']);
    }

    protected function getService(): CmsPageServiceInterface
    {
        return $this->cmsPageService;
    }

    protected function resourceClass(): string
    {
        return CmsPageResource::class;
    }

    protected function collectionClass(): string
    {
        return CmsPageCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'slug',
            'status',
            'published_at',
            'sort_order',
        ];
    }

    public const INDEX_FILTERS = ['search', 'status', 'dateRange'];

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
        return CmsPageService::DEFAULT_RELATIONS;
    }

    protected function showWith(): array
    {
        return CmsPageService::DEFAULT_RELATIONS;
    }

    protected function createdMessage(): string
    {
        return __('cms::app.cms-pages.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('cms::app.cms-pages.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('cms::app.cms-pages.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('cms::app.cms-pages.not-found');
    }

    public function index(TenantResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->handleShow($id);
    }

    public function store(StoreCmsPageRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function update(UpdateCmsPageRequest $request, int $id): JsonResponse
    {
        if ($response = $this->guardTenantOwnership($id)) {
            return $response;
        }

        $this->cmsPageService->updateOne($request->validated(), $id);

        return $this->messageResponse($this->updatedMessage(), true, 200);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->handleDestroy($id);
    }

    /**
     * POST /publish — draft → published (REQ-043-001).
     */
    public function publish(CmsPageRevisionRequest $request, int $id): JsonResponse
    {
        return $this->applyTransition($id, CmsPageStatus::PUBLISHED, $request->expectedRevision());
    }

    /**
     * POST /archive — takes a page off the public surface.
     */
    public function archive(CmsPageRevisionRequest $request, int $id): JsonResponse
    {
        return $this->applyTransition($id, CmsPageStatus::ARCHIVED, $request->expectedRevision());
    }

    /**
     * PATCH /status — the generic form, which also covers restoring an
     * archived page to draft for revision.
     */
    public function transition(TransitionCmsPageStatusRequest $request, int $id): JsonResponse
    {
        return $this->applyTransition(
            $id,
            CmsPageStatus::from((int) $request->validated()['status']),
            $request->expectedRevision(),
        );
    }

    /**
     * An illegal transition is a client error (422), not a server fault — it
     * is reported distinctly from a missing page (404).
     */
    protected function applyTransition(int $id, CmsPageStatus $status, ?int $revision): JsonResponse
    {
        if ($guard = $this->guardTenantOwnership($id)) {
            return $guard;
        }

        $this->cmsPageService->transitionStatus($id, $status, revision: $revision);

        return $this->messageResponse(
            __('cms::app.cms-pages.status-updated-successfully'),
            true,
            200,
        );
    }

    public function preview(int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->privateResponse(
            $this->successResponse(new PreviewResource($this->cmsPageService->preview($id), preview: true)),
        );
    }

    public function previewLink(CmsPageRevisionRequest $request, int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->privateResponse($this->successResponse(
            $this->cmsPageService->createPreviewLink($id, $request->expectedRevision()),
        ));
    }

    public function revisions(int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->privateResponse($this->successResponse($this->cmsPageService->revisions($id)));
    }

    public function restoreRevision(CmsPageRevisionRequest $request, int $id, int $revision): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->resourceResponse(
            $this->cmsPageService->restoreRevision($id, $revision, $request->expectedRevision()),
        );
    }

    public function schedule(ScheduleCmsPageRequest $request, int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->resourceResponse($this->cmsPageService->schedule(
            $id, $request->publicationTime(), $request->expectedRevision(),
        ));
    }

    public function cancelSchedule(CmsPageRevisionRequest $request, int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->resourceResponse(
            $this->cmsPageService->cancelSchedule($id, $request->expectedRevision()),
        );
    }

    public function attachMedia(CmsPageMediaRequest $request, int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->resourceResponse(
            $this->cmsPageService->attachMedia($id, $request->file('file'), $request->validated()),
        );
    }

    public function media(int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->privateResponse($this->successResponse(
            (new CmsPageResource($this->cmsPageService->findOneById($id, CmsPageService::DEFAULT_RELATIONS)))->resolve()['media'],
        ));
    }

    public function updateMedia(CmsPageMediaRequest $request, int $id, int $mediaId): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->resourceResponse(
            $this->cmsPageService->changeMedia($id, $mediaId, $request->validated()),
        );
    }

    public function detachMedia(CmsPageRevisionRequest $request, int $id, int $mediaId): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->resourceResponse(
            $this->cmsPageService->changeMedia($id, $mediaId, $request->validated(), remove: true),
        );
    }

    private function resourceResponse(\Modules\Cms\App\Models\CmsPage $page): JsonResponse
    {
        return $this->privateResponse($this->successResponse(new CmsPageResource($page)));
    }

    private function privateResponse(JsonResponse $response): JsonResponse
    {
        return $response->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
