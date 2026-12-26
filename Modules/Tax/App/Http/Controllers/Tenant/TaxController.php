<?php

declare(strict_types=1);

namespace Modules\Tax\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Support\AdminDropdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantResourceIndexRequest;
use Modules\Tax\App\Contracts\TaxServiceInterface;
use Modules\Tax\App\Http\Requests\Tenant\Tax\StoreTaxRequest;
use Modules\Tax\App\Http\Requests\Tenant\Tax\UpdateTaxRequest;
use Modules\Tax\App\resources\Tenant\Tax\TaxCollection;
use Modules\Tax\App\resources\Tenant\Tax\TaxDropdownCollection;
use Modules\Tax\App\resources\Tenant\Tax\TaxResource;

class TaxController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected TaxServiceInterface $taxService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:taxes.show'])->only(['index', 'show', 'listDropdown']);
        $this->middleware(['tenantPermission:taxes.create'])->only(['store']);
        $this->middleware(['tenantPermission:taxes.update'])->only(['update', 'toggleIsActive']);
        $this->middleware(['tenantPermission:taxes.destroy'])->only(['destroy']);
    }

    protected function getService(): TaxServiceInterface
    {
        return $this->taxService;
    }

    protected function resourceClass(): string
    {
        return TaxResource::class;
    }

    protected function collectionClass(): string
    {
        return TaxCollection::class;
    }

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'code',
            'rate',
            'is_active',
        ];
    }

    /**
     * Resolve the authenticated tenant's ID from the active guard.
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public const INDEX_FILTERS = ['search', 'isActive', 'countryId', 'dateRange'];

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
        return ['translations', 'country'];
    }

    protected function indexSelected(): array
    {
        return ['id', 'code', 'rate', 'country_id', 'is_active', 'created_at'];
    }

    protected function showWith(): array
    {
        return ['translations', 'country'];
    }

    protected function createdMessage(): string
    {
        return __('tax::app.taxes.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('tax::app.taxes.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('tax::app.taxes.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('tax::app.taxes.not-found');
    }

    /**
     * Verify the record belongs to the authenticated tenant.
     * Throws a "not found" message so it maps to 404, never 403 (Principle I).
     */
    protected function requireTenantOwnership(int $id): void
    {
        $tax = $this->taxService->findOneById($id);
        if ((int) $tax->tenant_id !== $this->resolvedTenantId()) {
            throw new \Exception(__('basemodule::app.not-found'));
        }
    }

    public function index(TenantResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown(): JsonResponse
    {
        try {
            $filters = array_merge(
                request()->only(['search', 'isActive', 'countryId']),
                ['tenantId' => $this->resolvedTenantId()],
            );
            $data = $this->taxService->getAll(
                $filters,
                with: [],
                selected: ['id', 'code', 'rate', 'country_id', 'is_active'],
                perPage: AdminDropdown::perPageFromRequestDefault(10),
            );

            return $this->successResponse(new TaxDropdownCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreTaxRequest $request): JsonResponse
    {
        return $this->handleStore($request);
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

    public function update(UpdateTaxRequest $request, int $id): JsonResponse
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
            $this->taxService->toggleIsActive($id);

            return $this->messageResponse(
                __('tax::app.taxes.is-active-updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
