<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Vendor;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Core\App\Contracts\ColorServiceInterface;
use Modules\Core\App\resources\Vendor\Color\ColorCollection;
use Modules\Core\App\resources\Vendor\Color\ColorResource;

/**
 * Vendor surface (guard: vendor-api) for reading platform-wide colors.
 *
 * REQ-062-001: a vendor admin can list and look up colors through the
 * vendor-api surface, gated by vendor.colors.show. Colors are platform-wide
 * reference data (not tenant-scoped), so no tenant filtering is applied —
 * the vendor sees the same set every surface sees. Delegates to the
 * ColorServiceInterface bound in CoreServiceProvider (022-core-audit).
 */
class ColorController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected ColorServiceInterface $colorService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:vendor.colors.show'])->only(['index', 'show']);
    }

    protected function getService(): ColorServiceInterface
    {
        return $this->colorService;
    }

    protected function resourceClass(): string
    {
        return ColorResource::class;
    }

    protected function collectionClass(): string
    {
        return ColorCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'title', 'code']);
    }

    protected function indexWith(): array
    {
        return ['translations'];
    }

    protected function showWith(): array
    {
        return ['translations'];
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }
}
