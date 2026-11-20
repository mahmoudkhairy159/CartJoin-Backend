<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Cms\App\Contracts\NavigationMenuServiceInterface;
use Modules\Cms\App\resources\Admin\NavigationMenu\NavigationMenuCollection;
use Modules\Cms\App\resources\Admin\NavigationMenu\NavigationMenuResource;
use Modules\Cms\App\Services\NavigationMenuService;
use Modules\Cms\App\Traits\HandlesEditorialWrites;

/**
 * Platform Admin moderation surface for navigation menus (REQ-043-005).
 * Cross-tenant read, plus a deactivate action for policy-violating menus.
 */
class NavigationMenuController extends BaseController
{
    use HandlesEditorialWrites;

    protected string $guard;

    protected array $_config;

    public function __construct(
        protected NavigationMenuServiceInterface $navigationMenuService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:navigation-menus.show'])->only(['index', 'show', 'revisions']);
        $this->middleware(['permission:navigation-menus.moderate'])->only(['moderate', 'release']);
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

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'location', 'isActive', 'tenantId', 'dateRange']);
    }

    protected function indexWith(): array
    {
        return array_merge(NavigationMenuService::DEFAULT_RELATIONS, ['tenant']);
    }

    protected function showWith(): array
    {
        return array_merge(NavigationMenuService::DEFAULT_RELATIONS, ['tenant']);
    }

    protected function notFoundMessage(): string
    {
        return __('cms::app.navigation-menus.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        try {
            $menu = $this->navigationMenuService->findOneById(
                $id,
                array_merge(NavigationMenuService::DEFAULT_RELATIONS, ['tenant']),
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

    public function moderate(Request $request, int $id): JsonResponse
    {
        return $this->editorialResponse(function () use ($request, $id): void {
            $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
            $this->navigationMenuService->moderate($id, $data['reason'] ?? null);
        }, __('cms::app.navigation-menus.moderated-successfully'));
    }

    public function release(Request $request, int $id): JsonResponse
    {
        return $this->editorialResponse(function () use ($request, $id): void {
            $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
            $this->navigationMenuService->release($id, $data['reason'] ?? null);
        }, __('cms::app.publication.moderation-released'));
    }

    public function revisions(int $id): JsonResponse
    {
        try {
            return $this->successResponse($this->navigationMenuService->revisions($id));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
