<?php

namespace Modules\Admin\App\Traits;

use Modules\Admin\App\Notifications\SendAdminOtpNotification;
use Modules\Admin\App\Notifications\SendAdminResetPasswordOtpNotification;
use Modules\Admin\App\Repositories\AdminOtpRepository;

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
        // Check if there is a valid OTP not expired
        $existingOtp = app(AdminOtpRepository::class)->getValidOtp($admin->id);

        if ($existingOtp) {
            return $existingOtp->code; // Return existing OTP if valid
        }

        // Generate and send a new OTP
        return $this->sendOtpCode($admin);
    }
    public function checkAndSendResetPasswordOtpCode($admin)
    {
        // Check if there is a valid OTP not expired
        $existingOtp = app(AdminOtpRepository::class)->getValidOtp($admin->id);

        if ($existingOtp) {
            return $existingOtp->code; // Return existing OTP if valid
        }

        // Generate and send a new OTP
        return $this->sendResetPasswordOtpCode($admin);
    }

    public  function sendOtpCode($Admin)
    {

        $otpCode = $this::generateOtp(self::OTP_LENGTH);
        $expiryDateTime = $this::generateOtpExpiryDateTime(self::OTP_EXPIRATION_TIME);

        app(AdminOtpRepository::class)->storeOtp($Admin->id, $otpCode, $expiryDateTime);

        $Admin->notify(new SendAdminOtpNotification($otpCode));

        return $otpCode;
    }
    public function sendResetPasswordOtpCode($Admin)
    {

        $otpCode = $this::generateOtp(self::OTP_LENGTH);
        $expiryDateTime = $this::generateOtpExpiryDateTime(self::OTP_EXPIRATION_TIME);

        app(AdminOtpRepository::class)->storeOtp($Admin->id, $otpCode, $expiryDateTime);

        $Admin->notify(new SendAdminResetPasswordOtpNotification($otpCode));

        return $otpCode;
    }


    public  function isValidOtpCode($Admin, $otpCode)
    {

        $otp = app(AdminOtpRepository::class)->getByAdminId($Admin->id);
        if ($otp && $otp->otp == $otpCode) {
            return true;
        }
        return false;
    }
    public function checkOtpCodeExpirationByAdminId(int $adminId): bool
    {
        return app(AdminOtpRepository::class)->checkOtpCodeExpirationByAdminId($adminId);
    }


    public function deleteAllOtps($AdminId)
    {
        return app(AdminOtpRepository::class)->deleteAllByAdminId($AdminId);
    }

    public  function resendOtpCode($Admin)
    {

        if (app(AdminOtpRepository::class)->getByAdminId($Admin->id)) {
            return false;
        }
        $otpCode = $this::generateOtp();
        $expiryDateTime = $this::generateOtpExpiryDateTime();

        app(AdminOtpRepository::class)->storeOtp($Admin->id, $otpCode, $expiryDateTime);

        $Admin->notify(new SendAdminOtpNotification($otpCode));

        return true;
    }
}
