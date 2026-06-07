<?php

namespace Modules\Maintenance\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Maintenance\App\Contracts\CarWashInterface;
use Modules\Maintenance\App\resources\Driver\CarWash\CarWashCollection;
use Modules\Maintenance\App\resources\Driver\CarWash\CarWashResource;

class CarWashController extends Controller
{
    use ApiResponseTrait;

    protected CarWashInterface $carWashService;

    protected $guard;

    /**
     * Constructor for CarWashController (Driver)
     */
    public function __construct(CarWashInterface $carWashService)
    {
        $this->guard = 'driver-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->carWashService = $carWashService;

        // Middleware
        $this->middleware('auth:'.$this->guard);
    }

    /**
     * Display a listing of car washes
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
            $data = $this->carWashService->list(
                $filters, $with, $selected, $sortBy, $sortDirection, $perPage
            );

            return $this->successResponse(new CarWashCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Show details of a specific car wash
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        try {
            $with = ['state', 'city'];
            $selected = [];

            $data = $this->carWashService->find((int) $id, $with, $selected);

            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->successResponse(new CarWashResource($data));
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
     * List nearby car washes based on latitude and longitude.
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
                    __('maintenance::app.car_washes.latitude_longitude_required', [], 'en'),
                    422
                );
            }
            // 'limit' can optionally be passed
            $limit = (int) request()->input('limit', 10);
            $filters = request()->all();
            $carWashes = $this->carWashService->nearbyCarWashes($filters, $limit);

            return $this->successResponse([
                'data' => CarWashResource::collection($carWashes),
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
