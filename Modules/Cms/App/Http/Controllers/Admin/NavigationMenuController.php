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

/**
 * Platform Admin moderation surface for navigation menus (REQ-043-005).
 * Cross-tenant read, plus a deactivate action for policy-violating menus.
 */
class NavigationMenuController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected NavigationMenuServiceInterface $navigationMenuService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:navigation-menus.show'])->only(['index', 'show']);
        $this->middleware(['permission:navigation-menus.moderate'])->only(['moderate']);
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

    /**
     * POST /cms/navigation-menus/{id}/moderate — force the menu inactive.
     * Idempotent: moderating an already inactive menu leaves it inactive.
     */
    public function moderate(int $id): JsonResponse
    {
        try {
            $menu = $this->navigationMenuService->findOneById($id);

            if ($menu->is_active) {
                $this->navigationMenuService->toggleIsActive($id);
            }

            return $this->messageResponse(
                __('cms::app.navigation-menus.moderated-successfully'),
                true,
                200,
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
