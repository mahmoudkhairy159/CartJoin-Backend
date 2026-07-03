<?php

declare(strict_types=1);

namespace Modules\Banner\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Banner\App\Contracts\BannerServiceInterface;
use Modules\Banner\App\Http\Requests\Admin\Banner\StoreBannerRequest;
use Modules\Banner\App\Http\Requests\Admin\Banner\UpdateBannerRequest;
use Modules\Banner\App\resources\Admin\Banner\BannerCollection;
use Modules\Banner\App\resources\Admin\Banner\BannerResource;
use Modules\BaseModule\App\Http\Controllers\BaseController;

class BannerController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected BannerServiceInterface $bannerService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:banners.show'])->only(['index', 'show']);
        $this->middleware(['permission:banners.create'])->only(['store']);
        $this->middleware(['permission:banners.update'])->only(['update', 'toggleIsActive']);
        $this->middleware(['permission:banners.destroy'])->only(['destroy']);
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
     * Admin is global — allow client-supplied tenantId and the rest of
     * the banner filters.
     */
    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'isActive', 'tenantId', 'placement', 'dateRange']);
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

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StoreBannerRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateBannerRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->handleDestroy($id);
    }

    public function toggleIsActive(int $id): JsonResponse
    {
        try {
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
