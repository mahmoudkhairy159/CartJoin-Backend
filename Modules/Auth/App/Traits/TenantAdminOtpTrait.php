<?php

declare(strict_types=1);

namespace Modules\Auth\App\Traits;

use Modules\TenantAdmin\App\Notifications\SendTenantAdminOtpNotification;
use Modules\TenantAdmin\App\Repositories\TenantOtpRepository;

trait TenantAdminOtpTrait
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

    public function checkAndSendOtpCode($tenantAdmin)
    {
        $existingOtp = app(TenantOtpRepository::class)->getValidOtp($tenantAdmin->id);

        if ($existingOtp) {
            return $existingOtp->code;
        }

        return $this->sendOtpCode($tenantAdmin);
    }

    public function sendOtpCode($tenantAdmin)
    {
        $otpCode = $this::generateOtp(self::OTP_LENGTH);
        $expiryDateTime = $this::generateOtpExpiryDateTime(self::OTP_EXPIRATION_TIME);

        app(TenantOtpRepository::class)->storeOtp($tenantAdmin->id, $otpCode, $expiryDateTime);
        $tenantAdmin->notify(new SendTenantAdminOtpNotification($otpCode));

        return $otpCode;
    }

    public function isValidOtpCode($tenantAdmin, $otpCode)
    {
        $otp = app(TenantOtpRepository::class)->getByTenantAdminId($tenantAdmin->id);

        return $otp && $otp->otp == $otpCode;
    }

    public function checkOtpCodeExpirationByTenantAdminId($tenantAdminId)
    {
        return app(TenantOtpRepository::class)->CheckOtpCodeExpirationByTenantAdminId($tenantAdminId);
    }

    public function deleteAllOtps($tenantAdminId)
    {
        return app(TenantOtpRepository::class)->deleteAllByTenantAdminId($tenantAdminId);
    }

    public function resendOtpCode($tenantAdmin)
    {
        if (app(TenantOtpRepository::class)->getByTenantAdminId($tenantAdmin->id)) {
            return false;
        }

        $otpCode = $this::generateOtp();
        $expiryDateTime = $this::generateOtpExpiryDateTime();

        app(TenantOtpRepository::class)->storeOtp($tenantAdmin->id, $otpCode, $expiryDateTime);
        $tenantAdmin->notify(new SendTenantAdminOtpNotification($otpCode));

        return true;
    }
}
