<?php

namespace Modules\Tenant\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Tenant\App\Http\Requests\Tenant\Auth\ForgotPasswordRequest;
use Modules\Tenant\App\Http\Requests\Tenant\Auth\ForgotPasswordResentCodeRequest;
use Modules\Tenant\App\Repositories\TenantAdminRepository;
use Modules\Tenant\App\Traits\TenantAdminOtpTrait;

// use Modules\UserNotification\App\Traits\NotificationTrait;

class ForgotPasswordController extends Controller
{
    use ApiResponseTrait, TenantAdminOtpTrait;

    /**
     * Handle forgot password request.
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    protected $_config;

    protected $guard;

    protected $tenantAdminRepository;

    public function __construct(TenantAdminRepository $tenantAdminRepository)
    {
        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->tenantAdminRepository = $tenantAdminRepository;
    }

    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {

        try {
            $credentials = $request->validated();
            $tenantAdmin = $this->tenantAdminRepository->where('email', $credentials['email'])->first();

            if (! $tenantAdmin) {
                return $this->errorResponse(
                    [],
                    __('tenant::app.tenant.auth.forgotPassword.tenantAdmin_not_found'),
                    404
                );
            }

            $this->checkAndSendOtpCode($tenantAdmin);

            return $this->successResponse(
                [],
                __('tenant::app.tenant.auth.forgotPassword.otp_code_email_sent_successfully'),
                200
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage(), $e->getCode()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function resendCode(ForgotPasswordResentCodeRequest $request)
    {
        try {

            $credentials = $request->validated();
            $tenantAdmin = $this->tenantAdminRepository->where('email', $credentials['email'])->first();

            if (! $tenantAdmin) {
                return $this->errorResponse(
                    [],
                    __('tenant::app.tenant.auth.forgotPassword.tenantAdmin_not_found'),
                    404
                );
            }

            $isrResented = $this->resendOtpCode($tenantAdmin);

            if (! $isrResented) {

                return $this->errorResponse(
                    [],
                    __('tenant::app.tenant.auth.otp.cant_resend_otp_code'),
                    400
                );
            }

            return $this->successResponse(
                [],
                __('tenant::app.tenant.auth.otp.otp_code_resend_successfully'),
                201
            );
        } catch (Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
