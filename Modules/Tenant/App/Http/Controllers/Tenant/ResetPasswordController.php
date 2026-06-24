<?php

namespace Modules\Tenant\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Modules\Tenant\App\Http\Requests\Tenant\Auth\TenantAdminResetPasswordRequest;
use Modules\Tenant\App\Http\Requests\Tenant\Auth\TenantAdminVerifyResetPasswordRequest;
use Modules\Tenant\App\Repositories\TenantAdminRepository;
use Modules\Tenant\App\Traits\TenantAdminOtpTrait;

class ResetPasswordController extends Controller
{
    use ApiResponseTrait, TenantAdminOtpTrait;

    protected $tenantAdminRepository;

    protected $_config;

    protected $guard;

    public function __construct(TenantAdminRepository $tenantAdminRepository)
    {
        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->tenantAdminRepository = $tenantAdminRepository;
    }

    public function reset(TenantAdminResetPasswordRequest $request): JsonResponse
    {
        try {

            $credentials = $request->only('email', 'password', 'password_confirmation', 'code');
            $otpCode = $request->code;
            $admin = $this->tenantAdminRepository->where('email', $credentials['email'])->first();
            if (! $admin) {
                return $this->errorResponse(
                    [],
                    __('tenant::app.tenant.auth.forgotPassword.admin_not_found'),
                    404
                );
            }
            $isValidOtp = $this->isValidOtpCode($admin, $otpCode);
            if (! $isValidOtp) {

                return $this->errorResponse(
                    [],
                    __('tenant::app.tenant.auth.otp.invalid_otp'),
                    400
                );
            }

            $status = $admin->forceFill([
                'password' => $request->password,
                'remember_token' => Str::random(60),
            ])->save();

            if ($status) {

                $this->deleteAllOtps($admin->id);

                return $this->successResponse(
                    [],
                    __('tenant::app.tenant.auth.resetPassword.reset-successfully'),
                    200
                );
            } else {
                return $this->errorResponse(
                    [],
                    __('tenant::app.tenant.auth.resetPassword.reset-failed'),
                    400
                );
            }
        } catch (Exception $e) {
            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function verify(TenantAdminVerifyResetPasswordRequest $request)
    {
        try {

            $data = $request->validated();
            $admin = $this->tenantAdminRepository->where('email', $data['email'])->first();
            $isValidOtp = $this->isValidOtpCode($admin, $data['code']);

            if (! $isValidOtp) {
                return $this->errorResponse(
                    [],
                    __('tenant::app.tenant.auth.otp.invalid_otp'),
                    400
                );
            }

            return $this->successResponse(
                [],
                __('tenant::app.tenant.auth.otp.valid_otp'),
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
