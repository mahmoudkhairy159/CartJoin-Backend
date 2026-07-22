<?php

namespace Modules\Core\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Contracts\CoreConfigServiceInterface;

class CoreConfigController extends Controller
{
    use ApiResponseTrait;

    protected $coreConfigService;

    protected $_config;

    protected $guard;

    public function __construct(CoreConfigServiceInterface $coreConfigService)
    {
        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->coreConfigService = $coreConfigService;
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {

        try {
            $data = $this->coreConfigService->getAllTenantConfigs();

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
            $data = $this->coreConfigService->getTenantTermsConfigs();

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
            $data = $this->coreConfigService->getWebTenantConfigs();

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
            $data = $this->coreConfigService->getMobileTenantConfigs();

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
            $data = $this->coreConfigService->getClientTermsConfigs();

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
