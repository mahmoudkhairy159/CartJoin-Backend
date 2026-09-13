<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Controllers\Tenant;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Cms\App\Contracts\ContentBlockServiceInterface;
use Modules\Cms\App\Http\Requests\Tenant\ContentBlock\StoreContentBlockRequest;
use Modules\Cms\App\Http\Requests\Tenant\ContentBlock\UpdateContentBlockRequest;
use Modules\Cms\App\resources\Tenant\ContentBlock\ContentBlockCollection;
use Modules\Cms\App\resources\Tenant\ContentBlock\ContentBlockResource;
use Modules\Cms\App\Services\ContentBlockService;
use Modules\Cms\App\Traits\TenantGuarded;

/**
 * Tenant Admin CRUD over the tenant's reusable content blocks (REQ-043-002).
 */
class ContentBlockController extends BaseController
{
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
        $this->middleware(['tenantPermission:content-blocks.show'])->only(['index', 'show']);
        $this->middleware(['tenantPermission:content-blocks.create'])->only(['store']);
        $this->middleware(['tenantPermission:content-blocks.update'])->only(['update', 'toggleIsActive']);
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
        return $this->handleStore($request);
    }

    public function update(UpdateContentBlockRequest $request, int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->handleDestroy($id);
    }

    public function toggleIsActive(int $id): JsonResponse
    {
        if ($guard = $this->guardTenantOwnership($id)) {
            return $guard;
        }

        try {
            $this->contentBlockService->toggleIsActive($id);

            return $this->messageResponse(
                __('cms::app.content-blocks.is-active-updated-successfully'),
                true,
                200,
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
