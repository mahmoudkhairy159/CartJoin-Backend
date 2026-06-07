<?php

namespace Modules\Vehicle\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Modules\Vehicle\App\Contracts\SpecialOptionServiceInterface;
use Modules\Vehicle\App\resources\Driver\SpecialOption\SpecialOptionResource;

class SpecialOptionController extends Controller
{
    use ApiResponseTrait;

    protected $specialOptionService;

    protected $_config;

    protected $guard;

    protected $with = [];

    public function __construct(SpecialOptionServiceInterface $specialOptionService)
    {
        $this->guard = 'vendor-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->specialOptionService = $specialOptionService;
        // permissions
        // $this->middleware('auth:' . $this->guard);
    }

    /**
     * Display a listing of special options
     *
     * @return \Illuminate\Http\JsonResponse Returns collection of special options
     *
     * @throws \Exception When something goes wrong retrieving the options
     */
    public function index()
    {
        try {
            $filters = request()->all();
            $filters['status'] = 1; // Only active options
            $data = $this->specialOptionService->list($filters, $this->with, [], 'order', 'asc');

            return $this->successResponse(SpecialOptionResource::collection($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Show details of a specific special option
     *
     * @param  string  $id  The ID of the special option
     * @return \Illuminate\Http\JsonResponse Returns special option resource
     *
     * @throws ModelNotFoundException When option not found
     * @throws \Exception When something else goes wrong
     */
    public function show($id)
    {
        try {
            $data = $this->specialOptionService->find($id, $this->with);

            return $this->successResponse(new SpecialOptionResource($data));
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
}

