<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\Vendor;

/**
 * Vendor-admin password-reset contract.
 * Mirrors the Tenant password-reset flow.
 * Implement once the Vendor module is available.
 */
interface PasswordResetServiceInterface
{
    /**
     * Generate and deliver an OTP to the given vendor-admin address.
     *
     * @throws \Exception
     */
    public function sendForgotPasswordOtp(string $email): bool;

    /**
     * Resend a fresh OTP (only when the previous one has expired).
     *
     * @throws \Exception
     */
    public function resendOtpCode(string $email): bool;

    /**
     * Verify the OTP and set the new password.
     *
     * @throws \Exception
     */
    public function resetPassword(string $email, string $password, string $otpCode): bool;

    /**
     * Verify the OTP without consuming it.
     *
     * @throws \Exception
     */
    public function verifyOtpCode(string $email, string $otpCode): bool;

    /**
     * Return true when an active (non-expired) OTP exists for the given vendor admin.
     */
    public function checkOtpCodeExpiration(int $vendorAdminId): bool;

    /**
     * Return true when an active (non-expired) OTP exists for the vendor admin
     * identified by email.
     */
    public function hasActiveOtpByEmail(string $email): bool;
}
