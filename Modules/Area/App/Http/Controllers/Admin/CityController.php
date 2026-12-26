<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Controllers\Admin;

use App\Support\AdminDropdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Area\App\Contracts\CityServiceInterface;
use Modules\Area\App\Http\Requests\Admin\ExportCitiesRequest;
use Modules\Area\App\Http\Requests\Admin\City\StoreCityRequest;
use Modules\Area\App\Http\Requests\Admin\City\UpdateCityRequest;
use Modules\Area\App\resources\Admin\City\CityCollection;
use Modules\Area\App\resources\Admin\City\CityDropdownCollection;
use Modules\Area\App\resources\Admin\City\CityResource;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CityController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected CityServiceInterface $cityService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:cities.show'])->only(['index', 'show', 'listDropdown', 'getByCountryId', 'getByStateId']);
        $this->middleware(['permission:cities.create'])->only(['store']);
        $this->middleware(['permission:cities.update'])->only(['update', 'toggleIsActive']);
        $this->middleware(['permission:cities.destroy'])->only(['destroy']);
        $this->middleware(['permission:cities.export'])->only(['exportCities']);
    }

    protected function getService(): CityServiceInterface
    {
        return $this->cityService;
    }

    protected function resourceClass(): string
    {
        return CityResource::class;
    }

    protected function collectionClass(): string
    {
        return CityCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'isActive', 'countryId', 'stateId']);
    }

    protected function indexWith(): array
    {
        return ['translations', 'state.translations', 'country.translations'];
    }

    protected function indexSelected(): array
    {
        return ['id', 'state_id', 'country_id', 'longitude', 'latitude', 'is_active', 'created_at'];
    }

    protected function showWith(): array
    {
        return ['translations', 'state.translations', 'country.translations'];
    }

    protected function createdMessage(): string
    {
        return __('area::app.cities.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('area::app.cities.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('area::app.cities.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('area::app.cities.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown(): JsonResponse
    {
        try {
            $filters = request()->only(['search', 'isActive', 'countryId', 'stateId']);
            $data = $this->cityService->getAll(
                $filters,
                with: ['translations:id,city_id,locale,name'],
                selected: ['id', 'state_id', 'country_id', 'is_active'],
                perPage: AdminDropdown::perPageFromRequestDefault(10),
            );

            return $this->successResponse(new CityDropdownCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function getByCountryId(int $countryId): JsonResponse
    {
        try {
            $data = $this->cityService->getByCountryId(
                $countryId,
                with: ['translations', 'state.translations'],
                perPage: AdminDropdown::perPageFromRequestDefault(10),
            );

            return $this->successResponse(new CityCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function getByStateId(int $stateId): JsonResponse
    {
        try {
            $data = $this->cityService->getByStateId(
                $stateId,
                with: ['translations', 'country.translations'],
                perPage: AdminDropdown::perPageFromRequestDefault(10),
            );

            return $this->successResponse(new CityCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreCityRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            $this->cityService->createOne($data);

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateCityRequest $request, int $id): JsonResponse
    {
        try {
            $this->cityService->findOneById($id);
            $this->cityService->updateOne($request->validated(), $id);

            return $this->messageResponse($this->updatedMessage(), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->cityService->findOneById($id);
            $this->cityService->deleteOne($id);

            return $this->messageResponse($this->deletedMessage(), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function toggleIsActive(int $id): JsonResponse
    {
        try {
            $this->cityService->findOneById($id);
            $this->cityService->toggleIsActive($id);

            return $this->messageResponse(
                __('area::app.cities.is-active-updated-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function exportCities(ExportCitiesRequest $request): JsonResponse|BinaryFileResponse
    {
        return $this->handleExport($request->validated());
    }
}
