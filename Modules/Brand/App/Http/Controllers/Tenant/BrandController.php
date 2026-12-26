<?php

declare(strict_types=1);

namespace Modules\Brand\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantResourceIndexRequest;
use Modules\Brand\App\Contracts\BrandServiceInterface;
use Modules\Brand\App\Http\Requests\Tenant\Brand\StoreBrandRequest;
use Modules\Brand\App\Http\Requests\Tenant\Brand\UpdateBrandRequest;
use Modules\Brand\App\resources\Tenant\Brand\BrandCollection;
use Modules\Brand\App\resources\Tenant\Brand\BrandResource;

class BrandController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected BrandServiceInterface $brandService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:brands.show'])->only(['index', 'show']);
        $this->middleware(['tenantPermission:brands.create'])->only(['store']);
        $this->middleware(['tenantPermission:brands.update'])->only(['update', 'toggleIsActive']);
        $this->middleware(['tenantPermission:brands.destroy'])->only(['destroy']);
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

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'is_active',
            'sort_order',
        ];
    }

    /**
     * Resolve the authenticated tenant's ID from the active guard.
     * Called within action methods — after auth middleware has run.
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public const INDEX_FILTERS = ['search', 'isActive', 'websiteUrl', 'dateRange'];

    /**
     * Force-scope every list to the authenticated tenant (Principle I).
     */
    protected function indexFilters(Request $request): array
    {
        return array_merge(
            parent::indexFilters($request),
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

    /**
     * Verify the record belongs to the authenticated tenant.
     * Throws a "not found" message so it maps to 404, never 403 (Principle I).
     */
    protected function requireTenantOwnership(int $id): void
    {
        $brand = $this->brandService->findOneById($id);

        if ((int) $brand->tenant_id !== $this->resolvedTenantId()) {
            throw new \Exception(__('basemodule::app.not-found'));
        }
    }

    public function index(TenantResourceIndexRequest $request): JsonResponse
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

    public function store(StoreBrandRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function update(UpdateBrandRequest $request, int $id): JsonResponse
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
}
