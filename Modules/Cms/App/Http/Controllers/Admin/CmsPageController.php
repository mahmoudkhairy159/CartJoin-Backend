<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Cms\App\Contracts\CmsPageServiceInterface;
use Modules\Cms\App\resources\Admin\CmsPage\CmsPageCollection;
use Modules\Cms\App\resources\Admin\CmsPage\CmsPageResource;
use Modules\Cms\App\resources\User\CmsPage\CmsPageResource as PreviewResource;
use Modules\Cms\App\Services\CmsPageService;

/**
 * Platform Admin moderation surface for CMS pages (REQ-043-005).
 *
 * Read + moderate only, deliberately: CMS content is tenant-owned with no
 * platform-global or template layer (per `specs/043-cms` Clarifications), so
 * the platform never authors or edits a tenant's pages — it can only take
 * policy-violating content off the public surface.
 */
class CmsPageController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected CmsPageServiceInterface $cmsPageService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:cms-pages.show'])->only(['index', 'show', 'revisions', 'preview']);
        $this->middleware(['permission:cms-pages.moderate'])->only(['moderate', 'release']);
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
     * Admin is global — `tenantId` is an allowed filter here, not an
     * injection risk, because this guard is the platform operator.
     */
    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'status', 'tenantId', 'dateRange']);
    }

    protected function indexWith(): array
    {
        return array_merge(CmsPageService::DEFAULT_RELATIONS, ['tenant']);
    }

    protected function showWith(): array
    {
        return array_merge(CmsPageService::DEFAULT_RELATIONS, ['tenant']);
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
        return $this->handleShow($id);
    }

    /**
     * POST /cms/pages/{id}/moderate
     *
     * Forces any tenant's page to `archived` regardless of its current state,
     * bypassing the tenant transition rules. The tenant can restore the page
     * to draft after a platform admin releases the hold.
     */
    public function moderate(Request $request, int $id): JsonResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:1000']])['reason'] ?? null;
        try {
            $this->cmsPageService->moderateArchive($id, $reason);

            return $this->messageResponse(
                __('cms::app.cms-pages.moderated-successfully'),
                true,
                200,
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function release(Request $request, int $id): JsonResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:1000']])['reason'] ?? null;
        $this->cmsPageService->releaseModeration($id, $reason);

        return $this->messageResponse(__('cms::app.publication.released'), true, 200);
    }

    public function revisions(int $id): JsonResponse
    {
        return $this->successResponse($this->cmsPageService->revisions($id))
            ->header('Cache-Control', 'private, no-store');
    }

    public function preview(Request $request, int $id): JsonResponse
    {
        $locale = $request->validate(['locale' => ['sometimes', 'required', 'in:en,ar']])['locale'] ?? app()->getLocale();
        app()->setLocale($locale);

        return $this->successResponse(new PreviewResource($this->cmsPageService->preview($id), preview: true))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
