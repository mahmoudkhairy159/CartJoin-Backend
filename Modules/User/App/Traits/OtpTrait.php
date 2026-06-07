<?php

namespace Modules\User\App\Traits;

use Modules\User\App\Contracts\OtpServiceInterface;
use Modules\User\App\Enums\OtpPurpose;
use Modules\User\App\Notifications\SendUserOtpNotification;
use Modules\User\App\Notifications\SendUserResetPasswordOtpNotification;

trait OtpTrait
{
    public function sendPurposeOtp($user, string $purpose, ?string $targetPhone = null): bool
    {
        $otp = app(OtpServiceInterface::class)->issueOtp($user->id, $purpose, $targetPhone);
        if (! $otp) {
            return false;
        }
        if ($purpose === OtpPurpose::PasswordReset->value) {
            $user->notify(new SendUserResetPasswordOtpNotification($otp->otp, $targetPhone));
        } else {
            $user->notify(new SendUserOtpNotification($otp->otp, $targetPhone));
        }

        return true;
    }

    public function resendPurposeOtp($user, string $purpose, ?string $targetPhone = null): bool
    {
        $otp = app(OtpServiceInterface::class)->resendOtp($user->id, $purpose, $targetPhone);
        if (! $otp) {
            return false;
        }

        if ($purpose === OtpPurpose::PasswordReset->value) {
            $user->notify(new SendUserResetPasswordOtpNotification($otp->otp, $targetPhone));
        } else {
            $user->notify(new SendUserOtpNotification($otp->otp, $targetPhone));
        }

        return true;
    }

    public function verifyPurposeOtp($user, string $otpCode, string $purpose, ?string $targetPhone = null): bool
    {
        return app(OtpServiceInterface::class)->verifyOtp($user->id, $otpCode, $purpose, $targetPhone);
    }
}
