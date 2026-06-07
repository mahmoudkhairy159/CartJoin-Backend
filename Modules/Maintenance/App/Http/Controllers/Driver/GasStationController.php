<?php

namespace Modules\Maintenance\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Maintenance\App\Contracts\GasStationInterface;
use Modules\Maintenance\App\resources\Driver\GasStation\GasStationCollection;
use Modules\Maintenance\App\resources\Driver\GasStation\GasStationResource;

class GasStationController extends Controller
{
    use ApiResponseTrait;

    protected GasStationInterface $gasStationService;

    protected $guard;

    /**
     * Constructor for GasStationController (Driver)
     */
    public function __construct(GasStationInterface $gasStationService)
    {
        $this->guard = 'driver-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->gasStationService = $gasStationService;

        // Middleware
        $this->middleware('auth:'.$this->guard);
    }

    /**
     * Display a listing of gas stations
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        try {
            $filters = request()->all();
            $with = ['state', 'city'];
            $selected = [];
            $perPage = request()->get('per_page', config('app.pagination.per_page', 15));
            $sortBy = request()->get('sort_by', 'created_at');
            $sortDirection = request()->get('sort_direction', 'desc');
            $filters['status'] = true;
            $data = $this->gasStationService->list(
                $filters, $with, $selected, $sortBy, $sortDirection, $perPage
            );

            return $this->successResponse(new GasStationCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Show details of a specific gas station
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        try {
            $with = ['state', 'city'];
            $selected = [];

            $data = $this->gasStationService->find((int) $id, $with, $selected);

            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->successResponse(new GasStationResource($data));
        } catch (Exception $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->errorResponse(
                    [$e->getMessage()],
                    __('app.not-found'),
                    404
                );
            }

            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * List nearby gas stations based on latitude and longitude.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function nearby()
    {
        try {
            $latitude = request()->input('latitude');
            $longitude = request()->input('longitude');

            if (is_null($latitude) || is_null($longitude)) {
                return $this->errorResponse(
                    [],
                    __('maintenance::app.gas_stations.latitude_longitude_required'),
                    422
                );
            }
            // 'limit' can optionally be passed
            $limit = (int) request()->input('limit', 10);
            $filters = request()->all();
            $stations = $this->gasStationService->nearbyGasStations($filters, $limit);

            return $this->successResponse([
                'data' => GasStationResource::collection($stations),
            ]);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
