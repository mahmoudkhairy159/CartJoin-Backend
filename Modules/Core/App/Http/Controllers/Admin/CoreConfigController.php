<?php

namespace Modules\Core\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Http\Requests\Admin\CoreConfig\UpdateCoreConfigRequest;
use Modules\Core\App\Repositories\CoreConfigRepository;

class CoreConfigController extends Controller
{
    use ApiResponseTrait;

    protected $coreConfigRepository;

    protected $_config;

    protected $guard;

    public function __construct(CoreConfigRepository $coreConfigRepository)
    {
        $this->guard = 'admin-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->coreConfigRepository = $coreConfigRepository;
        // permissions
        $this->middleware('auth:'.$this->guard, ['except' => ['terms', 'driverTerms', 'tenantTerms', 'clientTerms']]);
        $this->middleware(['permission:configs.show'])->only(['index']);
        $this->middleware(['permission:configs.update'])->only(['update']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            $data = $this->coreConfigRepository->getConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('app.something-went-wrong'),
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
            $updated = $this->coreConfigRepository->updateConfigs($requestConfigs);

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
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function terms()
    {
        try {
            $data = $this->coreConfigRepository->getTermsConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function driverTerms()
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

    public function tenantTerms()
    {
        try {
            $data = $this->coreConfigRepository->getTenantTermsConfigs();

            return $this->successResponse($data);
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('app.something-went-wrong'),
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
                __('app.something-went-wrong'),
                500
            );
        }
    }
}
