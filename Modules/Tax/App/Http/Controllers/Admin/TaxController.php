<?php

declare(strict_types=1);

namespace Modules\Tax\App\Http\Controllers\Admin;

use App\Support\AdminDropdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Tax\App\Contracts\TaxServiceInterface;
use Modules\Tax\App\Http\Requests\Admin\ExportTaxesRequest;
use Modules\Tax\App\Http\Requests\Admin\Tax\StoreTaxRequest;
use Modules\Tax\App\Http\Requests\Admin\Tax\UpdateTaxRequest;
use Modules\Tax\App\resources\Admin\Tax\TaxCollection;
use Modules\Tax\App\resources\Admin\Tax\TaxDropdownCollection;
use Modules\Tax\App\resources\Admin\Tax\TaxResource;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TaxController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected TaxServiceInterface $taxService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:taxes.show'])->only(['index', 'show', 'listDropdown']);
        $this->middleware(['permission:taxes.create'])->only(['store']);
        $this->middleware(['permission:taxes.update'])->only(['update', 'toggleIsActive']);
        $this->middleware(['permission:taxes.destroy'])->only(['destroy']);
        $this->middleware(['permission:taxes.export'])->only(['exportTaxes']);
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
     * Admin is global — allows client-supplied tenantId, countryId, isActive, search.
     */
    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'isActive', 'tenantId', 'countryId', 'dateRange']);
    }

    protected function indexWith(): array
    {
        return ['translations', 'country', 'tenant'];
    }

    protected function indexSelected(): array
    {
        return ['id', 'tenant_id', 'code', 'rate', 'country_id', 'is_active', 'created_at'];
    }

    protected function showWith(): array
    {
        return ['translations', 'country', 'tenant'];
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

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown(): JsonResponse
    {
        try {
            $filters = request()->only(['search', 'isActive', 'tenantId', 'countryId']);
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
        return $this->handleShow($id);
    }

    public function update(UpdateTaxRequest $request, int $id): JsonResponse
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

    public function exportTaxes(ExportTaxesRequest $request): JsonResponse|BinaryFileResponse
    {
        return $this->handleExport($request->validated());
    }
}
