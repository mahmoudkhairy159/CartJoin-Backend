<?php

namespace Modules\Vehicle\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Vehicle\App\Contracts\VehicleBrandServiceInterface;
use Modules\Vehicle\App\resources\Driver\Brand\VehicleBrandResource;
use Modules\Vehicle\App\resources\Driver\Brand\VehicleBrandTreeResource;

class VehicleBrandController extends Controller
{
    use ApiResponseTrait;

    protected $vehicleBrandService;

    protected $_config;

    protected $guard;

    protected $with = ['country'];

    public function __construct(VehicleBrandServiceInterface $vehicleBrandService)
    {
        $this->guard = 'vendor-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->vehicleBrandService = $vehicleBrandService;
        // permissions
        // $this->middleware('auth:' . $this->guard);
    }

    /**
     * Display a listing of vehicle brands
     *
     * @return \Illuminate\Http\JsonResponse Returns paginated collection of vehicle brands
     *
     * @throws \Exception When something goes wrong retrieving the brands
     */
    public function index()
    {
        try {
            $data = $this->vehicleBrandService->list(request()->all(), $this->with);

            return $this->successResponse(VehicleBrandResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Show details of a specific vehicle brand
     *
     * @param  string  $id  The ID of the vehicle brand
     * @return \Illuminate\Http\JsonResponse Returns vehicle brand resource
     *
     * @throws ModelNotFoundException When brand not found
     * @throws \Exception When something else goes wrong
     */
    public function show($id)
    {
        try {
            $data = $this->vehicleBrandService->find($id, $this->with);

            return $this->successResponse(new VehicleBrandResource($data));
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
     * Get all vehicle brands for a specific country
     *
     * @param  string  $country_id  The ID of the country to filter brands by
     * @return \Illuminate\Http\JsonResponse Returns collection of vehicle brands for the given country
     *
     * @throws \Exception When retrieval fails
     */
    public function getByCountryId($country_id)
    {
        try {
            $data = $this->vehicleBrandService->getByCountryId($country_id, $this->with);

            return $this->successResponse(VehicleBrandResource::collection($data));
        } catch (\Exception $e) {
            return $this->errorResponse([$e->getMessage()], __('app.something-went-wrong'), 500);
        }
    }

    /**
     * get one or all brands with models an type
     *
     * @param  int  $id  The ID of the vehicle brand
     * @return \Illuminate\Http\JsonResponse Returns vehicle brand resource
     *
     * @throws ModelNotFoundException When brand not found
     * @throws \Exception When something else goes wrong
     */
    public function getFullBrandsTree(?int $id = null)
    {
        try {
            $data = $id
                    ? new VehicleBrandTreeResource($this->vehicleBrandService->find($id, ['models', 'models.types']))
                    : VehicleBrandTreeResource::collection($this->vehicleBrandService->list(request()->all(), ['models', 'models.types']));

            return $this->successResponse($data);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.not-found'),
                404
            );
        } catch (\Throwable $e) {
            // Catch any other unexpected error
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
