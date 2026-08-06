<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Vendor;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Core\App\Contracts\TagServiceInterface;
use Modules\Core\App\resources\Vendor\Tag\TagCollection;
use Modules\Core\App\resources\Vendor\Tag\TagResource;

/**
 * Vendor surface (guard: vendor-api) for reading platform-wide tags.
 *
 * REQ-062-002: a vendor admin can list tags through the vendor-api surface,
 * gated by vendor.tags.show. Tags are platform-wide reference data (not
 * tenant-scoped). Delegates to the TagServiceInterface bound in
 * CoreServiceProvider (022-core-audit). Read-only.
 */
class TagController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected TagServiceInterface $tagService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:vendor.tags.show'])->only(['index']);
    }

    protected function getService(): TagServiceInterface
    {
        return $this->tagService;
    }

    protected function resourceClass(): string
    {
        return TagResource::class;
    }

    protected function collectionClass(): string
    {
        return TagCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'isActive']);
    }

    protected function indexWith(): array
    {
        return [];
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }
}
