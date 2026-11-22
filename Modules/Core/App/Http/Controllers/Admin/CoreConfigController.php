<?php

declare(strict_types=1);

namespace Modules\Core\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Modules\Core\App\Contracts\CoreConfigServiceInterface;
use Modules\Core\App\Http\Requests\Admin\CoreConfig\UpdateCoreConfigRequest;
use Modules\Settings\App\Contracts\SettingRevisionReadInterface;
use Modules\Settings\App\Services\SettingRevisions;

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
        $this->middleware('auth:'.$this->guard, ['except' => ['tenantTerms', 'clientTerms']]);
        $this->middleware(['permission:configs.show'])->only(['index']);
        $this->middleware(['permission:configs.update'])->only(['update']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        try {
            return app(SettingRevisionReadInterface::class)->read('core', null, fn () => $this->successResponse($this->coreConfigService->getConfigs()));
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
            $updated = $this->coreConfigService->updateConfigs($requestConfigs, SettingRevisions::expected($request));

            if ($updated) {
                return $this->messageResponse(
                    __('core::app.configs.updated-successfully'),
                    true,
                    200
                )->header(SettingRevisions::HEADER, (string) app(SettingRevisionReadInterface::class)->current('core', null));
            }

            return $this->messageResponse(
                __('core::app.configs.updated-failed'),
                false,
                400
            );

        } catch (HttpResponseException $e) {
            throw $e;
        } catch (Exception $e) {
            report($e);

            return $this->errorResponse(
                [],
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
            report($e);

            return $this->errorResponse(
                [],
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
            report($e);

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
