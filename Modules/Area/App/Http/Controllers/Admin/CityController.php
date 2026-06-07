<?php

namespace Modules\Area\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminDropdown;
use App\Traits\ApiResponseTrait;
use App\Types\CacheKeysType;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Area\App\Exports\CitiesExport;
use Modules\Area\App\Http\Requests\Admin\City\StoreCityRequest;
use Modules\Area\App\Http\Requests\Admin\City\UpdateCityRequest;
use Modules\Area\App\Repositories\CityRepository;
use Modules\Area\App\resources\Admin\City\CityCollection;
use Modules\Area\App\resources\Admin\City\CityDropdownCollection;
use Modules\Area\App\resources\Admin\City\CityDropdownResource;
use Modules\Area\App\resources\Admin\City\CityResource;

class CityController extends Controller
{
    use ApiResponseTrait;

    protected $cityRepository;

    protected $_config;

    protected $guard;

    public function __construct(CityRepository $cityRepository)
    {
        $this->guard = 'admin-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->cityRepository = $cityRepository;
        // permissions
        $this->middleware('auth:' . $this->guard);
        $this->middleware(['permission:cities.show'])->only(['index', 'show', 'getByCountryId', 'getByStateId']);
        $this->middleware(['permission:cities.create'])->only(['store']);
        $this->middleware(['permission:cities.update'])->only(['update']);
        $this->middleware(['permission:cities.destroy'])->only(['destroy', 'forceDelete', 'restore', 'getOnlyTrashed']);
        $this->middleware(['permission:cities.export'])->only(['exportCities']);
    }

    public function listDropdown()
    {
        try {
            $filters = request()->all();
            $data = $this->cityRepository->listForDropdown($filters, AdminDropdown::perPageFromIndex());

            if ($data instanceof LengthAwarePaginator) {
                return $this->successResponse(new CityDropdownCollection($data));
            }

            return $this->successResponse(CityDropdownResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $data = $this->cityRepository->getAll()->paginate();
            if (! $data) {
                return $this->messageResponse(
                    __("app.data_not_found'"),
                    false,
                    404
                );
            }

            return $this->successResponse(new CityCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function getByStateId($city_id)
    {
        try {
            $data = $this->cityRepository->getCitiesByStateId($city_id)->get();

            return $this->successResponse(CityResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function getByCountryId($country_id)
    {
        try {
            $data = $this->cityRepository->getCitiesByCountryId($country_id)->paginate();

            return $this->successResponse(new CityCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Export cities to Excel file and download directly.
     */
    public function exportCities()
    {
        try {
            $result = $this->downloadCitiesExport(
                request()->all(),
                1000
            );

            if (is_array($result)) {
                if (! $result['success']) {
                    return $this->errorResponse(
                        $result['errors'] ?? [],
                        $result['message'],
                        400
                    );
                }

                return $this->successResponse(
                    $result['data'],
                    $result['message']
                );
            }

            return $result;
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreCityRequest $request)
    {
        try {
            $data = $request->validated();
            $data['created_by'] = auth()->guard($this->guard)->id();
            $created = $this->cityRepository->create($data);

            if ($created) {
                $this->clearCitiesCache();
                $this->clearCitiesByCountyIdCache($created->country_id);

                return $this->messageResponse(
                    __('area::app.cities.created-successfully'),
                    true,
                    201
                );
            }

            return $this->messageResponse(
                __('area::app.cities.created-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Show the specified resource.
     */
    public function show($id)
    {
        try {
            $data = $this->cityRepository->findOrFail($id);

            return $this->successResponse(new CityResource($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateCityRequest $request, $id)
    {
        try {
            $city = $this->cityRepository->findOrFail($id);
            $data = $request->validated();
            $data['updated_by'] = auth()->guard($this->guard)->id();
            $updated = $this->cityRepository->update($data, $id);

            if ($updated) {
                $this->clearCitiesCache();
                $this->clearCitiesByCountyIdCache($city->country_id);

                return $this->messageResponse(
                    __('area::app.cities.updated-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('area::app.cities.updated-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        try {
            $city = $this->cityRepository->findOrFail($id);
            $deleted = $this->cityRepository->delete($id);
            if ($deleted) {
                $this->clearCitiesCache();
                $this->clearCitiesByCountyIdCache($city->country_id);

                return $this->messageResponse(
                    __('area::app.cities.deleted-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('area::app.cities.deleted-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /***********Trashed model SoftDeletes**************/
    public function getOnlyTrashed()
    {
        try {
            $data = $this->cityRepository->getOnlyTrashed()->paginate();

            return $this->successResponse(new CityCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function forceDelete($id)
    {
        try {
            $deleted = $this->cityRepository->forceDelete($id);
            if ($deleted) {
                return $this->messageResponse(
                    __('area::app.cities.deleted-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('area::app.cities.deleted-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function restore($id)
    {
        try {
            $restored = $this->cityRepository->restore($id);
            if ($restored) {
                $this->clearCitiesCache();
                $this->clearCitiesByCountyIdCache($restored->country_id);

                return $this->messageResponse(
                    __('area::app.cities.restored-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('area::app.cities.restored-failed'),
                false,
                400
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /***********Trashed model SoftDeletes**************/
    private function clearCitiesCache()
    {
        $this->deleteCache(CacheKeysType::CITIES_CACHE);
    }

    private function clearCitiesByCountyIdCache($country_id)
    {
        $this->deleteCache(CacheKeysType::citiesCacheKey($country_id));
    }

    private function downloadCitiesExport(array $filters = [], int $chunkSize = 1000)
    {
        try {
            $estimatedCount = $this->cityRepository->getCitiesCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('area::app.export.no_cities_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $export = new CitiesExport($filters, $chunkSize);
            $fileName = 'cities_export_' . now()->format('Y_m_d_H_i_s') . '.xlsx';

            return Excel::download($export, $fileName, ExcelFormat::XLSX, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('area::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }
}
