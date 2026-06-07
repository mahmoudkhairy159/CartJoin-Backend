<?php

namespace Modules\Maintenance\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Maintenance\App\Contracts\OfficeInterface;
use Modules\Maintenance\App\resources\Driver\Office\OfficeCollection;
use Modules\Maintenance\App\resources\Driver\Office\OfficeResource;

class OfficeController extends Controller
{
    use ApiResponseTrait;

    protected OfficeInterface $officeService;

    protected $guard;

    /**
     * Constructor for OfficeController (Driver)
     */
    public function __construct(OfficeInterface $officeService)
    {
        $this->guard = 'driver-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->officeService = $officeService;

        // Middleware
        $this->middleware('auth:'.$this->guard);
    }

    /**
     * Display a listing of offices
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
            $data = $this->officeService->list(
                $filters, $with, $selected, $sortBy, $sortDirection, $perPage
            );

            return $this->successResponse(new OfficeCollection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Show details of a specific office
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show($id)
    {
        try {
            $with = ['state', 'city'];
            $selected = [];

            $data = $this->officeService->find((int) $id, $with, $selected);

            if (! $data) {
                return $this->errorResponse(
                    [],
                    __('app.not-found'),
                    404
                );
            }

            return $this->successResponse(new OfficeResource($data));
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
     * List nearby offices based on latitude and longitude.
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
                    __('maintenance::app.offices.latitude_longitude_required', [], 'en'),
                    422
                );
            }
            // 'limit' can optionally be passed
            $limit = (int) request()->input('limit', 10);
            $filters = request()->all();
            $offices = $this->officeService->nearbyOffices($filters, $limit);

            return $this->successResponse([
                'data' => OfficeResource::collection($offices),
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
