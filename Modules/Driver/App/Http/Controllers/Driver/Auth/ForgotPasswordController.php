<?php

namespace Modules\Driver\App\Http\Controllers\Driver\Auth;

use App\Http\Controllers\Controller;
use App\Support\PhoneNormalizer;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Support\Facades\Auth;
use Modules\Driver\App\Enums\OtpPurpose;
use Modules\Driver\App\Http\Requests\Driver\Auth\ForgotPasswordRequest;
use Modules\Driver\App\Repositories\DriverRepository;
use Modules\Driver\App\Traits\OtpTrait;

class ForgotPasswordController extends Controller
{
    use ApiResponseTrait, OtpTrait;

    protected $driverRepository;

    protected $_config;

    protected $guard;

    public function __construct(DriverRepository $driverRepository)
    {
        $this->guard = 'driver-api';
        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config');
        $this->driverRepository = $driverRepository;
    }

    public function forgot(ForgotPasswordRequest $request)
    {
        try {
            [$driver, $isEmail, $normalizedPhone] = $this->resolveDriverByIdentity((string) $request->identity);
            if (! $driver) {
                return $this->errorResponse([], __('driver::app.auth.reset-password.driver-not-found'), 404);
            }

            $isSended = $this->sendPurposeOtp(
                $driver,
                OtpPurpose::PasswordReset->value,
                $isEmail ? null : $normalizedPhone
            );

            if (! $isSended) {

                return $this->errorResponse(
                    [],
                    __('driver::app.auth.otp.cant_resend_otp_code'),
                    400
                );
            }

            return $this->successResponse(
                [],
                __('driver::app.auth.otp.otp_sent_successfully'),
                201
            );
        } catch (Exception $e) {
            // return  $this->messageResponse( $e->getMessage());
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    public function resend(ForgotPasswordRequest $request)
    {
        try {
            [$driver, $isEmail, $normalizedPhone] = $this->resolveDriverByIdentity((string) $request->identity);
            if (! $driver) {
                return $this->errorResponse([], __('driver::app.auth.reset-password.driver-not-found'), 404);
            }

            $isrResented = $this->resendPurposeOtp(
                $driver,
                OtpPurpose::PasswordReset->value,
                $isEmail ? null : $normalizedPhone
            );

            if (! $isrResented) {

                return $this->errorResponse(
                    [],
                    __('driver::app.auth.otp.cant_resend_otp_code'),
                    400
                );
            }

            return $this->successResponse(
                [],
                __('driver::app.auth.otp.otp_sent_successfully'),
                201
            );
        } catch (Exception $e) {
            // return  $this->messageResponse( $e->getMessage());
            return $this->errorResponse(
                [$e->getMessage()],
                __('app.something-went-wrong'),
                500
            );
        }
    }

    private function resolveDriverByIdentity(string $identity): array
    {
        $identity = trim($identity);
        $isEmail = filter_var($identity, FILTER_VALIDATE_EMAIL) !== false;
        $normalizedPhone = $isEmail ? null : PhoneNormalizer::normalizePhone($identity);

        $driver = $isEmail
            ? $this->driverRepository->where('email', $identity)->first()
            : ($normalizedPhone ? $this->driverRepository->findByPhone($normalizedPhone) : null);

        return [$driver, $isEmail, $normalizedPhone];
    }
}
