<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Controllers\Admin;

use App\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Modules\Area\App\Contracts\CityServiceInterface;
use Modules\Area\App\Http\Requests\Admin\ExportCitiesRequest;
use Modules\Area\App\Http\Requests\Admin\City\StoreCityRequest;
use Modules\Area\App\Http\Requests\Admin\City\UpdateCityRequest;
use Modules\Area\App\Http\Requests\GeoPageRequest;
use Modules\Area\App\resources\Admin\City\CityCollection;
use Modules\Area\App\resources\Admin\City\CityDropdownCollection;
use Modules\Area\App\resources\Admin\City\CityResource;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Admin\AdminResourceIndexRequest;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CityController extends BaseController
{
    protected string $guard;

    public function __construct(
        protected CityServiceInterface $cityService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);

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

    public const INDEX_FILTERS = ['search', 'isActive', 'countryId', 'stateId'];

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

    public function index(AdminResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown(AdminResourceIndexRequest $request): JsonResponse
    {
        try {
            $filters = $request->safe()->only(['search', 'isActive', 'countryId', 'stateId']);
            $data = $this->cityService->getAll(
                $filters,
                with: ['translations:id,city_id,locale,name'],
                selected: ['id', 'state_id', 'country_id', 'is_active'],
                perPage: ApiPagination::limit($request->validated('per_page'), 10),
            );

            return $this->successResponse(new CityDropdownCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function getByCountryId(GeoPageRequest $request, int $countryId): JsonResponse
    {
        try {
            $data = $this->cityService->getByCountryId(
                $countryId,
                with: ['translations', 'state.translations'],
                perPage: $request->perPage(10),
            );

            return $this->successResponse(new CityCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function getByStateId(GeoPageRequest $request, int $stateId): JsonResponse
    {
        try {
            $data = $this->cityService->getByStateId(
                $stateId,
                with: ['translations', 'country.translations'],
                perPage: $request->perPage(10),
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
