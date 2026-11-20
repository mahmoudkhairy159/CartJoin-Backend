<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Controllers\Tenant;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Cms\App\Contracts\NavigationMenuServiceInterface;
use Modules\Cms\App\Http\Requests\Tenant\NavigationMenu\StoreNavigationMenuRequest;
use Modules\Cms\App\Http\Requests\Tenant\NavigationMenu\UpdateNavigationMenuRequest;
use Modules\Cms\App\resources\Tenant\NavigationMenu\NavigationMenuCollection;
use Modules\Cms\App\resources\Tenant\NavigationMenu\NavigationMenuResource;
use Modules\Cms\App\Services\NavigationMenuService;
use Modules\Cms\App\Traits\HandlesEditorialWrites;
use Modules\Cms\App\Traits\TenantGuarded;

/**
 * Tenant Admin CRUD over the tenant's navigation menus and their nested,
 * ordered items (REQ-043-003).
 */
class NavigationMenuController extends BaseController
{
    use HandlesEditorialWrites;
    use TenantGuarded;

    protected string $guard;

    protected array $_config;

    public function __construct(
        protected NavigationMenuServiceInterface $navigationMenuService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:navigation-menus.show'])->only(['index', 'show', 'revisions']);
        $this->middleware(['tenantPermission:navigation-menus.create'])->only(['store']);
        $this->middleware(['tenantPermission:navigation-menus.update'])->only(['update', 'toggleIsActive', 'publish', 'restore']);
        $this->middleware(['tenantPermission:navigation-menus.destroy'])->only(['destroy']);
    }

    protected function getService(): NavigationMenuServiceInterface
    {
        return $this->navigationMenuService;
    }

    protected function resourceClass(): string
    {
        return NavigationMenuResource::class;
    }

    protected function collectionClass(): string
    {
        return NavigationMenuCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'is_active',
        ];
    }

    protected function indexFilters(Request $request): array
    {
        return array_merge(
            $request->only(['search', 'location', 'isActive', 'dateRange']),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return NavigationMenuService::DEFAULT_RELATIONS;
    }

    protected function showWith(): array
    {
        return NavigationMenuService::DEFAULT_RELATIONS;
    }

    protected function createdMessage(): string
    {
        return __('cms::app.navigation-menus.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('cms::app.navigation-menus.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('cms::app.navigation-menus.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('cms::app.navigation-menus.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    /**
     * Item link targets are resolved so the management UI can show what each
     * item actually points at, not just a bare (entity_type, entity_id) pair.
     */
    public function show(int $id): JsonResponse
    {
        if ($guard = $this->guardTenantOwnership($id)) {
            return $guard;
        }

        try {
            $menu = $this->navigationMenuService->findOneById(
                $id,
                NavigationMenuService::DEFAULT_RELATIONS,
            );

            return $this->successResponse(
                new NavigationMenuResource(
                    $this->navigationMenuService->resolveItemTargets($menu)
                )
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function store(StoreNavigationMenuRequest $request): JsonResponse
    {
        return $this->editorialResponse(fn () => $this->navigationMenuService->createOne($request->validated()), $this->createdMessage(), 201);
    }

    public function update(UpdateNavigationMenuRequest $request, int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->editorialResponse(
            fn () => $this->navigationMenuService->updateOne($request->validated(), $id),
            $this->updatedMessage(),
        );
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->editorialResponse(
            fn () => $this->navigationMenuService->deleteOne($id),
            $this->deletedMessage(),
        );
    }

    public function toggleIsActive(int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->editorialResponse(
            fn () => $this->navigationMenuService->toggleIsActive($id),
            __('cms::app.navigation-menus.is-active-updated-successfully'),
        );
    }

    public function publish(Request $request, int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->editorialResponse(function () use ($request, $id): void {
            $request->validate(['revision' => ['required', 'integer', 'min:0']]);
            $this->navigationMenuService->publish($id, $request->integer('revision'));
        }, $this->updatedMessage());
    }

    public function revisions(int $id): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->successResponse($this->navigationMenuService->revisions($id));
    }

    public function restore(Request $request, int $id, int $revisionId): JsonResponse
    {
        return $this->guardTenantOwnership($id) ?? $this->editorialResponse(function () use ($request, $id, $revisionId): void {
            $request->validate(['revision' => ['required', 'integer', 'min:0']]);
            $this->navigationMenuService->restoreRevision($id, $revisionId, $request->integer('revision'));
        }, $this->updatedMessage());
    }
}
