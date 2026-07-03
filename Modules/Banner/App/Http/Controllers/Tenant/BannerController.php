<?php

declare(strict_types=1);

namespace Modules\Banner\App\Http\Controllers\Tenant;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Banner\App\Contracts\BannerServiceInterface;
use Modules\Banner\App\Http\Requests\Tenant\Banner\StoreBannerRequest;
use Modules\Banner\App\Http\Requests\Tenant\Banner\UpdateBannerRequest;
use Modules\Banner\App\resources\Tenant\Banner\BannerCollection;
use Modules\Banner\App\resources\Tenant\Banner\BannerResource;
use Modules\BaseModule\App\Http\Controllers\BaseController;

class BannerController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected BannerServiceInterface $bannerService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:banners.show'])->only(['index', 'show']);
        $this->middleware(['tenantPermission:banners.create'])->only(['store']);
        $this->middleware(['tenantPermission:banners.update'])->only(['update', 'toggleIsActive']);
        $this->middleware(['tenantPermission:banners.destroy'])->only(['destroy']);
    }

    protected function getService(): BannerServiceInterface
    {
        return $this->bannerService;
    }

    protected function resourceClass(): string
    {
        return BannerResource::class;
    }

    protected function collectionClass(): string
    {
        return BannerCollection::class;
    }

    /**
     * Resolve the authenticated tenant's ID from the active guard.
     * Called within action methods — after auth middleware has run.
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = Auth::guard($this->guard)->user()?->tenant_id;

        abort_if($tenantId === null, 401);

        return (int) $tenantId;
    }

    /**
     * Force-scope every list to the authenticated tenant (Principle I).
     */
    protected function indexFilters(Request $request): array
    {
        return array_merge(
            $request->only(['search', 'isActive', 'placement', 'dateRange']),
            ['tenantId' => $this->resolvedTenantId()],
        );
    }

    protected function indexWith(): array
    {
        return ['translations'];
    }

    protected function showWith(): array
    {
        return ['translations'];
    }

    protected function createdMessage(): string
    {
        return __('banner::app.banners.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('banner::app.banners.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('banner::app.banners.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('banner::app.banners.not-found');
    }

    /**
     * Verify the record belongs to the authenticated tenant.
     * Throws a "not found" message so it maps to 404, never 403 (Principle I).
     */
    protected function requireTenantOwnership(int $id): void
    {
        $banner = $this->bannerService->findOneById($id);

        if ((int) $banner->tenant_id !== $this->resolvedTenantId()) {
            throw new \Exception(__('basemodule::app.not-found'));
        }
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleShow($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function store(StoreBannerRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function update(UpdateBannerRequest $request, int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleUpdate($request, $id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);

            return $this->handleDestroy($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function toggleIsActive(int $id): JsonResponse
    {
        try {
            $this->requireTenantOwnership($id);
            $this->bannerService->toggleIsActive($id);

            return $this->messageResponse(
                __('banner::app.banners.is-active-updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
