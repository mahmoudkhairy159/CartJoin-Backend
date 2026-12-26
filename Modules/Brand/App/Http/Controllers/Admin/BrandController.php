<?php

declare(strict_types=1);

namespace Modules\Brand\App\Http\Controllers\Admin;

use App\Support\AdminDropdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Brand\App\Contracts\BrandServiceInterface;
use Modules\Brand\App\Http\Requests\Admin\ExportBrandsRequest;
use Modules\Brand\App\Http\Requests\Admin\Brand\StoreBrandRequest;
use Modules\Brand\App\Http\Requests\Admin\Brand\UpdateBrandRequest;
use Modules\Brand\App\resources\Admin\Brand\BrandCollection;
use Modules\Brand\App\resources\Admin\Brand\BrandDropdownCollection;
use Modules\Brand\App\resources\Admin\Brand\BrandResource;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BrandController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected BrandServiceInterface $brandService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:brands.show'])->only(['index', 'show', 'listDropdown']);
        $this->middleware(['permission:brands.create'])->only(['store']);
        $this->middleware(['permission:brands.update'])->only(['update', 'toggleIsActive']);
        $this->middleware(['permission:brands.destroy'])->only(['destroy']);
        $this->middleware(['permission:brands.export'])->only(['exportBrands']);
    }

    protected function getService(): BrandServiceInterface
    {
        return $this->brandService;
    }

    protected function resourceClass(): string
    {
        return BrandResource::class;
    }

    protected function collectionClass(): string
    {
        return BrandCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        // Admin is global — allow client-supplied tenantId, search, websiteUrl, isActive, dateRange.
        return $request->only(['search', 'isActive', 'tenantId', 'websiteUrl', 'dateRange']);
    }

    protected function indexWith(): array
    {
        // `tenant.translations`: BrandResource embeds the owning tenant's
        // translated name, so load it here instead of N+1 per row.
        return ['translations', 'tenant.translations'];
    }

    protected function indexSelected(): array
    {
        return ['id', 'tenant_id', 'image', 'website_url', 'is_active', 'sort_order', 'created_at'];
    }

    protected function showWith(): array
    {
        return ['translations', 'tenant.translations'];
    }

    protected function createdMessage(): string
    {
        return __('brand::app.brands.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('brand::app.brands.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('brand::app.brands.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('brand::app.brands.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown(): JsonResponse
    {
        try {
            $filters = request()->only(['search', 'isActive', 'tenantId']);
            $data = $this->brandService->getAll(
                $filters,
                with: ['translations'],
                selected: ['id', 'tenant_id', 'image', 'is_active', 'sort_order', 'created_at'],
                perPage: AdminDropdown::perPageFromRequestDefault(10),
            );

            return $this->successResponse(new BrandDropdownCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreBrandRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateBrandRequest $request, int $id): JsonResponse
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
            $this->brandService->toggleIsActive($id);

            return $this->messageResponse(
                __('brand::app.brands.is-active-updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function exportBrands(ExportBrandsRequest $request): JsonResponse|BinaryFileResponse
    {
        return $this->handleExport($request->validated());
    }
}
