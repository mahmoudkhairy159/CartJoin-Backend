<?php

declare(strict_types=1);

namespace Modules\Area\App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Area\App\Contracts\CityServiceInterface;
use Modules\Area\App\resources\Vendor\City\CityCollection;
use Modules\Area\App\resources\Vendor\City\CityResource;

class CityController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected CityServiceInterface $cityService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $filters = ['isActive' => 1];
            if ($request->filled('country_id')) {
                $filters['countryId'] = $request->get('country_id');
            }
            if ($request->filled('state_id')) {
                $filters['stateId'] = $request->get('state_id');
            }

            $data = $this->cityService->getAll(
                $filters,
                with: ['translations'],
                selected: ['id', 'state_id', 'country_id', 'is_active'],
                perPage: (int) $request->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new CityCollection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function getByCountryId(int $countryId): JsonResponse
    {
        try {
            $data = $this->cityService->getByCountryId(
                $countryId,
                filters: ['isActive' => 1],
                with: ['translations'],
                perPage: (int) request()->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new CityCollection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function getByStateId(int $stateId): JsonResponse
    {
        try {
            $data = $this->cityService->getByStateId(
                $stateId,
                filters: ['isActive' => 1],
                with: ['translations'],
                perPage: (int) request()->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new CityCollection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $city = $this->cityService->findOneById($id, with: ['translations']);

            return $this->successResponse(new CityResource($city));
        } catch (\Exception $e) {
            return $this->errorResponse([], __('area::app.cities.not-found'), 404);
        }
    }
}
