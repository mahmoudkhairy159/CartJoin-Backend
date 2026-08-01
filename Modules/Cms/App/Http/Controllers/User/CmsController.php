<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cms\App\Contracts\CmsPageServiceInterface;
use Modules\Cms\App\Contracts\ContentBlockServiceInterface;
use Modules\Cms\App\Contracts\NavigationMenuServiceInterface;
use Modules\Cms\App\resources\User\CmsPage\CmsPageResource;
use Modules\Cms\App\resources\User\ContentBlock\ContentBlockResource;
use Modules\Cms\App\resources\User\NavigationMenu\NavigationMenuResource;
use Modules\Cms\App\Support\StorefrontTenantResolver;

/**
 * Public storefront read surface for CMS content (REQ-043-004).
 *
 * Deliberately **guard-free**: policy and informational pages exist largely
 * for pre-signup visitors, so requiring `auth:user-api` — as the original
 * module scaffold did — would hide them from the exact audience that needs
 * them most. Authentication is optional; when a token is present its tenant
 * claim is used, otherwise the tenant is resolved from the request host or a
 * validated `X-Tenant-Id` header (see StorefrontTenantResolver).
 *
 * Only published pages and active blocks/menus of the resolved tenant are
 * visible. Everything else — drafts, archived pages, another tenant's
 * content, an unresolvable tenant — answers 404, never 403, so neither
 * content nor tenant existence can be enumerated (Principle I).
 */
class CmsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected CmsPageServiceInterface $cmsPageService,
        protected ContentBlockServiceInterface $contentBlockService,
        protected NavigationMenuServiceInterface $navigationMenuService,
        protected StorefrontTenantResolver $tenantResolver,
    ) {}

    /**
     * GET /api/user/v1/cms/pages — published pages of the resolved tenant.
     */
    public function pages(Request $request): JsonResponse
    {
        return $this->withTenant($request, 'cms::app.cms-pages.not-found',
            fn (int $id) => $this->successResponse(
                CmsPageResource::collection($this->cmsPageService->getPublishedForTenant($id)),
            ),
        );
    }

    /**
     * GET /api/user/v1/cms/pages/{slug} — one published page, addressed by
     * its canonical or per-locale translated slug.
     */
    public function page(Request $request, string $slug): JsonResponse
    {
        return $this->withTenant($request, 'cms::app.cms-pages.not-found',
            function (int $tenantId) use ($slug): JsonResponse {
                $page = $this->cmsPageService->findPublishedBySlug($tenantId, $slug);

                if ($page === null) {
                    return $this->notFound('cms::app.cms-pages.not-found');
                }

                return $this->successResponse(new CmsPageResource($page));
            },
        );
    }

    /**
     * GET /api/user/v1/cms/content-blocks — every active block of the tenant,
     * so a storefront can hydrate its chrome in a single request.
     */
    public function contentBlocks(Request $request): JsonResponse
    {
        return $this->withTenant($request, 'cms::app.content-blocks.not-found',
            fn (int $id) => $this->successResponse(
                ContentBlockResource::collection($this->contentBlockService->getActiveForTenant($id)),
            ),
        );
    }

    /**
     * GET /api/user/v1/cms/content-blocks/{key} — an active block by key,
     * rendered in the request locale (REQ-043-002).
     */
    public function contentBlock(Request $request, string $key): JsonResponse
    {
        return $this->withTenant($request, 'cms::app.content-blocks.not-found',
            function (int $tenantId) use ($key): JsonResponse {
                $block = $this->contentBlockService->findActiveByKey($tenantId, $key);

                if ($block === null) {
                    return $this->notFound('cms::app.content-blocks.not-found');
                }

                return $this->successResponse(new ContentBlockResource($block));
            },
        );
    }

    /**
     * GET /api/user/v1/cms/navigation-menus/{location} — an active menu with
     * ordered items and resolved link targets (REQ-043-003).
     */
    public function navigationMenu(Request $request, string $location): JsonResponse
    {
        return $this->withTenant($request, 'cms::app.navigation-menus.not-found',
            function (int $tenantId) use ($location): JsonResponse {
                $menu = $this->navigationMenuService->findActiveByLocation($tenantId, $location);

                if ($menu === null) {
                    return $this->notFound('cms::app.navigation-menus.not-found');
                }

                return $this->successResponse(new NavigationMenuResource($menu));
            },
        );
    }

    /**
     * Resolve the storefront tenant and execute the callback, or return 404.
     *
     * Centralises the repeated resolve + null-check pattern across all five
     * public actions so the action methods stay declarative.
     */
    protected function withTenant(Request $request, string $messageKey, callable $action): JsonResponse
    {
        $tenantId = $this->tenantResolver->resolve($request);

        if ($tenantId === null) {
            return $this->notFound($messageKey);
        }

        return $action($tenantId);
    }

    protected function notFound(string $messageKey): JsonResponse
    {
        return $this->errorResponse([], __($messageKey), 404);
    }
}
