<?php

declare(strict_types=1);

namespace Modules\Auth\App\Traits;

use Modules\Auth\App\Contracts\User\OtpServiceInterface;
use Modules\Auth\App\Enums\OtpPurpose;
use Modules\Auth\App\Notifications\User\SendUserOtpNotification;
use Modules\Auth\App\Notifications\User\SendUserResetPasswordOtpNotification;

trait OtpTrait
{
    public function sendPurposeOtp($user, int $purpose, ?string $targetPhone = null): bool
    {
        $otp = app(OtpServiceInterface::class)->issueOtp($user->id, $purpose, $targetPhone);
        if (! $otp) {
            return false;
        }

        if ($purpose === OtpPurpose::PasswordReset->value) {
            $user->notify(new SendUserResetPasswordOtpNotification($otp->code, $targetPhone, $otp->validForMinutes));
        } else {
            $user->notify(new SendUserOtpNotification($otp->code, $targetPhone, $otp->validForMinutes));
        }

        return true;
    }

    public function resendPurposeOtp($user, int $purpose, ?string $targetPhone = null): bool
    {
        $otp = app(OtpServiceInterface::class)->resendOtp($user->id, $purpose, $targetPhone);
        if (! $otp) {
            return false;
        }

        if ($purpose === OtpPurpose::PasswordReset->value) {
            $user->notify(new SendUserResetPasswordOtpNotification($otp->code, $targetPhone, $otp->validForMinutes));
        } else {
            $user->notify(new SendUserOtpNotification($otp->code, $targetPhone, $otp->validForMinutes));
        }

        return true;
    }

    public function verifyPurposeOtp($user, string $otpCode, int $purpose, ?string $targetPhone = null): bool
    {
        return app(OtpServiceInterface::class)->verifyOtp($user->id, $otpCode, $purpose, $targetPhone);
    }
}
