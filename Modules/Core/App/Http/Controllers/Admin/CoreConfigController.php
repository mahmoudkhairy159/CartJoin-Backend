<?php

namespace Modules\Core\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Contracts\CoreConfigServiceInterface;
use Modules\Core\App\Http\Requests\Admin\CoreConfig\UpdateCoreConfigRequest;

class CoreConfigController extends Controller
{
    use ApiResponseTrait;

    protected $coreConfigService;

    protected $_config;

    protected $guard;

    public function __construct(CoreConfigServiceInterface $coreConfigService)
    {
        $this->guard = 'admin-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->coreConfigService = $coreConfigService;
        // permissions
        $this->middleware('auth:'.$this->guard, ['except' => ['terms', 'tenantTerms', 'clientTerms']]);
        $this->middleware(['permission:configs.show'])->only(['index']);
        $this->middleware(['permission:configs.update'])->only(['update']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $data = $this->coreConfigService->getConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateCoreConfigRequest $request)
    {

        try {
            $requestConfigs = $request->validated();
            $updated = $this->coreConfigService->updateConfigs($requestConfigs);

            if ($updated) {
                return $this->messageResponse(
                    __('core::app.configs.updated-successfully'),
                    true,
                    200
                );
            }

            return $this->messageResponse(
                __('core::app.configs.updated-failed'),
                false,
                400
            );

        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function terms()
    {
        try {
            $data = $this->coreConfigService->getTermsConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function tenantTerms()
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
