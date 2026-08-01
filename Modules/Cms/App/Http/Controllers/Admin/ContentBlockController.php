<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Cms\App\Contracts\ContentBlockServiceInterface;
use Modules\Cms\App\resources\Admin\ContentBlock\ContentBlockCollection;
use Modules\Cms\App\resources\Admin\ContentBlock\ContentBlockResource;
use Modules\Cms\App\Services\ContentBlockService;

/**
 * Platform Admin moderation surface for content blocks (REQ-043-005).
 * Cross-tenant read, plus a deactivate action that takes a policy-violating
 * block off the public surface. The platform never authors tenant content.
 */
class ContentBlockController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected ContentBlockServiceInterface $contentBlockService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:content-blocks.show'])->only(['index', 'show']);
        $this->middleware(['permission:content-blocks.moderate'])->only(['moderate']);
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

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'type', 'isActive', 'tenantId', 'dateRange']);
    }

    protected function indexWith(): array
    {
        return array_merge(ContentBlockService::DEFAULT_RELATIONS, ['tenant']);
    }

    protected function showWith(): array
    {
        return array_merge(ContentBlockService::DEFAULT_RELATIONS, ['tenant']);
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
        return $this->handleShow($id);
    }

    /**
     * POST /cms/content-blocks/{id}/moderate — force the block inactive so it
     * stops rendering on the storefront. Idempotent: moderating an already
     * inactive block leaves it inactive.
     */
    public function moderate(int $id): JsonResponse
    {
        try {
            $block = $this->contentBlockService->findOneById($id);

            if ($block->is_active) {
                $this->contentBlockService->toggleIsActive($id);
            }

            return $this->messageResponse(
                __('cms::app.content-blocks.moderated-successfully'),
                true,
                200,
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
