<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Controllers\Tenant;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Cms\App\Contracts\CmsPageServiceInterface;
use Modules\Cms\App\Enums\CmsPageStatus;
use Modules\Cms\App\Http\Requests\Tenant\CmsPage\StoreCmsPageRequest;
use Modules\Cms\App\Http\Requests\Tenant\CmsPage\TransitionCmsPageStatusRequest;
use Modules\Cms\App\Http\Requests\Tenant\CmsPage\UpdateCmsPageRequest;
use Modules\Cms\App\resources\Tenant\CmsPage\CmsPageCollection;
use Modules\Cms\App\resources\Tenant\CmsPage\CmsPageResource;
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
        $this->middleware(['tenantPermission:cms-pages.show'])->only(['index', 'show']);
        $this->middleware(['tenantPermission:cms-pages.create'])->only(['store']);
        $this->middleware(['tenantPermission:cms-pages.update'])->only(['update']);
        $this->middleware(['tenantPermission:cms-pages.publish'])->only(['publish', 'archive', 'transition']);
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

    /**
     * Force-scope every list to the authenticated tenant (Principle I).
     */
    protected function indexFilters(Request $request): array
    {
        return array_merge(
            $request->only(['search', 'status', 'dateRange']),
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

    public function index(Request $request): JsonResponse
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
        return $this->guardTenantOwnership($id) ?? $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->handleDestroy($id);
    }

    /**
     * POST /publish — draft → published (REQ-043-001).
     */
    public function publish(int $id): JsonResponse
    {
        return $this->applyTransition($id, CmsPageStatus::PUBLISHED);
    }

    /**
     * POST /archive — takes a page off the public surface.
     */
    public function archive(int $id): JsonResponse
    {
        return $this->applyTransition($id, CmsPageStatus::ARCHIVED);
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
        );
    }

    /**
     * An illegal transition is a client error (422), not a server fault — it
     * is reported distinctly from a missing page (404).
     */
    protected function applyTransition(int $id, CmsPageStatus $status): JsonResponse
    {
        if ($guard = $this->guardTenantOwnership($id)) {
            return $guard;
        }

        try {
            $this->cmsPageService->transitionStatus($id, $status);
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], $e->getMessage(), 422);
        }

        return $this->messageResponse(
            __('cms::app.cms-pages.status-updated-successfully'),
            true,
            200,
        );
    }
}
