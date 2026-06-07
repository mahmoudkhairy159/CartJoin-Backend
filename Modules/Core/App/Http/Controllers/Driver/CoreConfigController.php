<?php

namespace Modules\Core\App\Http\Controllers\Driver;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Repositories\CoreConfigRepository;

class CoreConfigController extends Controller
{
    use ApiResponseTrait;

    protected $coreConfigRepository;

    protected $_config;

    protected $guard;

    public function __construct(CoreConfigRepository $coreConfigRepository)
    {
        $this->guard = 'driver-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->coreConfigRepository = $coreConfigRepository;
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $data = $this->coreConfigRepository->getAllDriverConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Display a listing of the resource.
     */
    public function web()
    {
        try {
            $data = $this->coreConfigRepository->getWebDriverConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Display a listing of the resource.
     */
    public function terms()
    {
        try {
            $data = $this->coreConfigRepository->getDriverTermsConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function mobile()
    {
        try {
            $data = $this->coreConfigRepository->getMobileDriverConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
