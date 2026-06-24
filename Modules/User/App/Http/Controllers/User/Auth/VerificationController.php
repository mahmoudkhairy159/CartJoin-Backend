<?php

namespace Modules\User\App\Http\Controllers\User\Auth;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Modules\User\App\Contracts\UserServiceInterface;
use Modules\User\App\Enums\OtpPurpose;
use Modules\User\App\Traits\OtpTrait;

class VerificationController extends Controller
{
    use ApiResponseTrait, OtpTrait;

    protected $userService;

    protected $_config;

    protected $guard;

    public function __construct(UserServiceInterface $userService)
    {
        $this->guard = 'user-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->userService = $userService;
        $this->middleware('auth:'.$this->guard);
    }

    /**
     * Resend the email verification notification.
     */
    public function resend(Request $request)
    {
        return $this->errorResponse([], 'OTP verification is disabled.', 404);

        try {

            $user = Auth::guard($this->guard)->user();
            if ($user->phone_verified_at) {
                return $this->errorResponse(
                    [],
                    __('user::app.auth.verification.already_verified'),
                    400
                );
            }
            $purpose = $user->is_active ? OtpPurpose::PhoneVerification->value : OtpPurpose::RegisterVerification->value;
            $isrResented = $this->resendPurposeOtp($user, $purpose);

            if (! $isrResented) {

                return $this->errorResponse(
                    [],
                    __('user::app.auth.verification.cant_resend_verification_otp_code'),
                    400
                );
            }

            return $this->successResponse(
                [],
                __('user::app.auth.verification.verification_otp_code_resend_successfully'),
                201
            );
        } catch (Exception $e) {
            // return  $this->messageResponse( $e->getMessage());
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    /**
     * Mark the authenticated user's email address as verified.
     *
     * @throws AuthorizationException
     */
    public function verify(Request $request)
    {
        return $this->errorResponse([], 'OTP verification is disabled.', 404);

        try {

            $validator = Validator::make($request->all(), [
                'code' => ['required', 'alpha_num'],
            ]);

            if ($validator->fails()) {
                return $this->errorResponse(
                    $validator->errors()->toArray(),
                    'Validation Error',
                    422
                );
            }
            $user = Auth::guard($this->guard)->user();

            if ($user->phone_verified_at) {

                return $this->errorResponse(
                    [],
                    __('user::app.auth.verification.already_verified'),
                    400
                );
            }

            $otpCode = $request->code;
            $isValidOtp = $this->verifyPurposeOtp($user, $otpCode, OtpPurpose::PhoneVerification->value)
                || $this->verifyPurposeOtp($user, $otpCode, OtpPurpose::RegisterVerification->value);

            if (! $isValidOtp) {

                return $this->errorResponse(
                    [],
                    __('user::app.auth.verification.invalid_otp'),
                    400
                );
            }

            $verified = $this->userService->verify($user->id);
            if (! $verified) {

                return $this->errorResponse(
                    [],
                    __('user::app.auth.verification.verification_failed'),
                    400
                );
            }

            return $this->successResponse(
                [],
                __('user::app.auth.verification.verified_successfully'),
                200
            );
        } catch (Exception $e) {
            // return  $this->messageResponse( $e->getMessage());
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
