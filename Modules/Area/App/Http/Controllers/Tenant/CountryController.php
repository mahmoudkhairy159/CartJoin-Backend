<?php

namespace Modules\Area\App\Http\Controllers\Tenant;

use Exception;
use App\Traits\ApiResponseTrait;
use App\Http\Controllers\Controller;
use App\Types\CacheKeysType;
use Illuminate\Support\Facades\Auth;

use Modules\Area\App\Repositories\CountryRepository;
use Modules\Area\App\resources\Tenant\Country\CountryResource;

class CountryController extends Controller
{
    use ApiResponseTrait;


    protected $countryRepository;

    protected $_config;
    protected $guard;

    public function __construct(CountryRepository $countryRepository)
    {


        $this->guard = 'user-api';
        request()->merge(['token' => 'true']);
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->countryRepository = $countryRepository;
        // permissions
        // $this->middleware('auth:' . $this->guard);
    }
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $currentLocale=core()->getCurrentLocale();
            $data = app( CacheKeysType::getCountriesCacheKeys()[$currentLocale] );
            //$data =  $this->countryRepository->getAllActive();
            if (!$data) {
                return $this->messageResponse(
                    __('basemodule::app.not-found'),
                    false,
                    404
                );
            }
            return $this->successResponse(CountryResource::collection($data));
        } catch (Exception $e) {


            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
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
            $data = $this->countryRepository->find($id);
            return $this->successResponse(new CountryResource($data));
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }



}
