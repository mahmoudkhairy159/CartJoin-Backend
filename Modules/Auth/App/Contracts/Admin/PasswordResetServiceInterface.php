<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\Admin;

interface PasswordResetServiceInterface
{
    /**
     * Generate and email an OTP to the given admin address.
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
     * Verify the OTP without consuming it (used for a two-step reset flow).
     *
     * @throws \Exception
     */
    public function verifyOtpCode(string $email, string $otpCode): bool;

    /**
     * Return true when an active (non-expired) OTP exists for the given admin.
     */
    public function checkOtpCodeExpirationByAdminId(int $adminId): bool;

    /**
     * Return true when an active (non-expired) OTP exists for the admin
     * identified by email.
     */
    public function hasActiveOtpByEmail(string $email): bool;
}
