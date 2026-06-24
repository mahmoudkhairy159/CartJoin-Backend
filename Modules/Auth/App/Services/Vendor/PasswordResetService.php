<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\Vendor;

use Exception;
use Modules\Auth\App\Contracts\Vendor\PasswordResetServiceInterface;

/**
 * Stub implementation for Vendor-admin password-reset.
 *
 * Implement once the Vendor module (VendorAdmin model, VendorOtpRepository,
 * SendVendorAdminOtpNotification) is available.
 */
class PasswordResetService implements PasswordResetServiceInterface
{
    /** @throws Exception */
    public function sendForgotPasswordOtp(string $email): bool
    {
        throw new Exception(__('auth::app.vendor.not-implemented'), 501);
    }

    /** @throws Exception */
    public function resendOtpCode(string $email): bool
    {
        throw new Exception(__('auth::app.vendor.not-implemented'), 501);
    }

    /** @throws Exception */
    public function resetPassword(string $email, string $password, string $otpCode): bool
    {
        throw new Exception(__('auth::app.vendor.not-implemented'), 501);
    }

    /** @throws Exception */
    public function verifyOtpCode(string $email, string $otpCode): bool
    {
        throw new Exception(__('auth::app.vendor.not-implemented'), 501);
    }

    public function checkOtpCodeExpiration(int $vendorAdminId): bool
    {
        return false;
    }
}
