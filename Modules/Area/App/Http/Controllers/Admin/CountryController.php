<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Controllers\Admin;

use App\Support\AdminDropdown;
use App\Types\CacheKeysType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Area\App\Contracts\CountryServiceInterface;
use Modules\Area\App\Http\Requests\Admin\Country\StoreCountryRequest;
use Modules\Area\App\Http\Requests\Admin\Country\UpdateCountryRequest;
use Modules\Area\App\resources\Admin\Country\CountryCollection;
use Modules\Area\App\resources\Admin\Country\CountryDropdownCollection;
use Modules\Area\App\resources\Admin\Country\CountryResource;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CountryController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected CountryServiceInterface $countryService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:countries.show'])->only(['index', 'show', 'listDropdown']);
        $this->middleware(['permission:countries.create'])->only(['store']);
        $this->middleware(['permission:countries.update'])->only(['update', 'toggleIsActive']);
        $this->middleware(['permission:countries.destroy'])->only(['destroy']);
        $this->middleware(['permission:countries.export'])->only(['exportCountries']);
    }

    protected function getService(): CountryServiceInterface
    {
        return $this->countryService;
    }

    protected function resourceClass(): string
    {
        return CountryResource::class;
    }

    protected function collectionClass(): string
    {
        return CountryCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'isActive', 'currencyId']);
    }

    protected function indexWith(): array
    {
        return ['translations', 'currency'];
    }

    protected function indexSelected(): array
    {
        return ['id', 'code', 'phone_code', 'timezone', 'currency_id', 'is_active', 'created_at'];
    }

    protected function showWith(): array
    {
        return ['translations', 'currency'];
    }

    protected function createdMessage(): string
    {
        return __('area::app.countries.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('area::app.countries.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('area::app.countries.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('area::app.countries.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown(): JsonResponse
    {
        try {
            $filters = request()->only(['search', 'isActive', 'currencyId']);
            $data = $this->countryService->getAll(
                $filters,
                with: [],
                selected: ['id', 'code', 'phone_code', 'is_active'],
                perPage: AdminDropdown::perPageFromRequestDefault(10),
            );

            return $this->successResponse(new CountryDropdownCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreCountryRequest $request): JsonResponse
    {
        $response = $this->handleStore($request);
        $this->deleteCache(CacheKeysType::CITIES_CACHE);

        return $response;
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateCountryRequest $request, int $id): JsonResponse
    {
        $response = $this->handleUpdate($request, $id);
        $this->deleteCache(CacheKeysType::CITIES_CACHE);

        return $response;
    }

    public function destroy(int $id): JsonResponse
    {
        $this->deleteCache(CacheKeysType::CITIES_CACHE);

        return $this->handleDestroy($id);
    }

    public function toggleIsActive(int $id): JsonResponse
    {
        try {
            $this->countryService->toggleIsActive($id);
            $this->deleteCache(CacheKeysType::CITIES_CACHE);

            return $this->messageResponse(
                __('area::app.countries.is-active-updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function exportCountries(): JsonResponse|BinaryFileResponse
    {
        return $this->handleExport(1000);
    }
}
