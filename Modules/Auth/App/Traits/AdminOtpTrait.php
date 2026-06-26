<?php

namespace Modules\Auth\App\Traits;

use Modules\Admin\App\Repositories\AdminOtpRepository;
use Modules\Auth\App\Notifications\Admin\SendAdminOtpNotification;
use Modules\Auth\App\Notifications\Admin\SendAdminResetPasswordOtpNotification;

trait AdminOtpTrait
{
    const OTP_LENGTH = 6;
    const OTP_EXPIRATION_TIME = 5;

    private static function generateOtp($length = 6)
    {
        return rand(pow(10, $length - 1), pow(10, $length) - 1);
    }

    private static function generateOtpExpiryDateTime($length = 5)
    {
        return now()->addMinutes($length);
    }

    public function checkAndSendOtpCode($admin)
    {
        $existingOtp = app(AdminOtpRepository::class)->getValidOtp($admin->id);

        if ($existingOtp) {
            return $existingOtp->code;
        }

        return $this->sendOtpCode($admin);
    }

    public function checkAndSendResetPasswordOtpCode($admin)
    {
        $existingOtp = app(AdminOtpRepository::class)->getValidOtp($admin->id);

        if ($existingOtp) {
            return $existingOtp->code;
        }

        return $this->sendResetPasswordOtpCode($admin);
    }

    public function sendOtpCode($admin)
    {
        $otpCode        = $this::generateOtp(self::OTP_LENGTH);
        $expiryDateTime = $this::generateOtpExpiryDateTime(self::OTP_EXPIRATION_TIME);

        app(AdminOtpRepository::class)->storeOtp($admin->id, $otpCode, $expiryDateTime);
        $admin->notify(new SendAdminOtpNotification($otpCode));

        return $otpCode;
    }

    public function sendResetPasswordOtpCode($admin)
    {
        $otpCode        = $this::generateOtp(self::OTP_LENGTH);
        $expiryDateTime = $this::generateOtpExpiryDateTime(self::OTP_EXPIRATION_TIME);

        app(AdminOtpRepository::class)->storeOtp($admin->id, $otpCode, $expiryDateTime);
        $admin->notify(new SendAdminResetPasswordOtpNotification($otpCode));

        return $otpCode;
    }

    public function isValidOtpCode($admin, $otpCode)
    {
        $otp = app(AdminOtpRepository::class)->getByAdminId($admin->id);

        return $otp && $otp->otp == $otpCode;
    }

    public function checkOtpCodeExpirationByAdminId(int $adminId): bool
    {
        return app(AdminOtpRepository::class)->checkOtpCodeExpirationByAdminId($adminId);
    }

    public function deleteAllOtps($adminId)
    {
        return app(AdminOtpRepository::class)->deleteAllByAdminId($adminId);
    }

    public function resendOtpCode($admin)
    {
        if (app(AdminOtpRepository::class)->getByAdminId($admin->id)) {
            return false;
        }

        $otpCode        = $this::generateOtp();
        $expiryDateTime = $this::generateOtpExpiryDateTime();

        app(AdminOtpRepository::class)->storeOtp($admin->id, $otpCode, $expiryDateTime);
        $admin->notify(new SendAdminOtpNotification($otpCode));

        return true;
    }
}
