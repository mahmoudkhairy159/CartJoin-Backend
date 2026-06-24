<?php

namespace Modules\User\App\Http\Controllers\User\Auth;

use App\Http\Controllers\Controller;
use App\Support\PhoneNormalizer;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\User\App\Enums\OtpPurpose;
use Modules\User\App\Http\Requests\User\Auth\ForgotPasswordRequest;
use Modules\User\App\Repositories\UserRepository;
use Modules\User\App\Traits\OtpTrait;

class ForgotPasswordController extends Controller
{
    use ApiResponseTrait, OtpTrait;

    protected $userRepository;

    protected $_config;

    protected $guard;

    public function __construct(UserRepository $userRepository)
    {
        $this->guard = 'user-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->userRepository = $userRepository;
    }

    public function forgot(ForgotPasswordRequest $request)
    {
        try {

            $identity = trim((string) $request->identity);
            $isEmail = filter_var($identity, FILTER_VALIDATE_EMAIL) !== false;
            $normalizedPhone = $isEmail ? null : PhoneNormalizer::normalizePhone($identity);

            $user = $isEmail
                ? $this->userRepository->where('email', $identity)->first()
                : ($normalizedPhone ? $this->userRepository->findByPhone($normalizedPhone) : null);
            if (! $user) {
                return $this->errorResponse([], __('user::app.auth.reset-password.user-not-found'), 404);
            }

            $isSended = $this->sendPurposeOtp(
                $user,
                OtpPurpose::PasswordReset->value,
                $isEmail ? null : $normalizedPhone
            );

            if (! $isSended) {

                return $this->errorResponse(
                    [],
                    __('user::app.auth.otp.cant_send'),
                    400
                );
            }

            return $this->successResponse(
                [],
                __('user::app.auth.otp.otp_sent_successfully'),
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

    public function resend(ForgotPasswordRequest $request)
    {
        try {

            $identity = trim((string) $request->identity);
            $isEmail = filter_var($identity, FILTER_VALIDATE_EMAIL) !== false;
            $normalizedPhone = $isEmail ? null : PhoneNormalizer::normalizePhone($identity);

            $user = $isEmail
                ? $this->userRepository->where('email', $identity)->first()
                : ($normalizedPhone ? $this->userRepository->findByPhone($normalizedPhone) : null);
            if (! $user) {
                return $this->errorResponse([], __('user::app.auth.reset-password.user-not-found'), 404);
            }

            $isrResented = $this->resendPurposeOtp(
                $user,
                OtpPurpose::PasswordReset->value,
                $isEmail ? null : $normalizedPhone
            );

            if (! $isrResented) {

                return $this->errorResponse(
                    [],
                    __('user::app.auth.otp.cant_send'),
                    400
                );
            }

            return $this->successResponse(
                [],
                __('user::app.auth.otp.otp_sent_successfully'),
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
}
