<?php

namespace Modules\Core\App\Http\Controllers\Tenant;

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
        $this->guard = 'tenant-api';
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
            $data = $this->coreConfigRepository->getAllTenantConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('basemodule::app.something-went-wrong'),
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
            $data = $this->coreConfigRepository->getTenantTermsConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('basemodule::app.something-went-wrong'),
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
            $data = $this->coreConfigRepository->getWebTenantConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function mobile()
    {
        try {
            $data = $this->coreConfigRepository->getMobileTenantConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function clientTerms()
    {
        try {
            $data = $this->coreConfigRepository->getClientTermsConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
