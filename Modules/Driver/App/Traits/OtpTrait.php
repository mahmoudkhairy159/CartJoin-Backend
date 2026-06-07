<?php

namespace Modules\Driver\App\Traits;

use Modules\Driver\App\Contracts\OtpServiceInterface;
use Modules\Driver\App\Enums\OtpPurpose;
use Modules\Driver\App\Notifications\SendDriverOtpNotification;
use Modules\Driver\App\Notifications\SendDriverResetPasswordOtpNotification;

trait OtpTrait
{
    public function sendPurposeOtp($driver, string $purpose, ?string $targetPhone = null): bool
    {
        $otp = app(OtpServiceInterface::class)->issueOtp($driver->id, $purpose, $targetPhone);
        if (! $otp) {
            return false;
        }
        if ($purpose === OtpPurpose::PasswordReset->value) {
            $driver->notify(new SendDriverResetPasswordOtpNotification($otp->otp, $targetPhone));
        } else {
            $driver->notify(new SendDriverOtpNotification($otp->otp, $targetPhone));
        }

        return true;
    }

    public function resendPurposeOtp($driver, string $purpose, ?string $targetPhone = null): bool
    {
        $otp = app(OtpServiceInterface::class)->resendOtp($driver->id, $purpose, $targetPhone);
        if (! $otp) {
            return false;
        }

        if ($purpose === OtpPurpose::PasswordReset->value) {
            $driver->notify(new SendDriverResetPasswordOtpNotification($otp->otp, $targetPhone));
        } else {
            $driver->notify(new SendDriverOtpNotification($otp->otp, $targetPhone));
        }

        return true;
    }

    public function verifyPurposeOtp($driver, string $otpCode, string $purpose, ?string $targetPhone = null): bool
    {
        return app(OtpServiceInterface::class)->verifyOtp($driver->id, $otpCode, $purpose, $targetPhone);
    }
}
