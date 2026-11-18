<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\User;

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
        $this->guard = 'user-api';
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
            $data = $this->coreConfigService->getAllClientConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            report($e);

            return $this->errorResponse(
                [],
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
            $data = $this->coreConfigService->getClientTermsConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            report($e);

            return $this->errorResponse(
                [],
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
            $data = $this->coreConfigService->getWebClientConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            report($e);

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function mobile()
    {
        try {
            $data = $this->coreConfigService->getMobileClientConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            report($e);

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
