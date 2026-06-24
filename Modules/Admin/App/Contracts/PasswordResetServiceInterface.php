<?php

declare(strict_types=1);

namespace Modules\Admin\App\Contracts;

interface PasswordResetServiceInterface
{
    /**
     * Send forgot password OTP
     *
     * @throws \Exception
     */
    public function sendForgotPasswordOtp(string $email): bool;

    /**
     * Resend OTP code
     *
     * @throws \Exception
     */
    public function resendOtpCode(string $email): bool;

    /**
     * Reset password with OTP verification
     *
     * @throws \Exception
     */
    public function resetPassword(string $email, string $password, string $otpCode): bool;

    /**
     * Verify OTP code
     *
     * @throws \Exception
     */
    public function verifyOtpCode(string $email, string $otpCode): bool;

    /**
     * Check if admin has active (non-expired) OTP code
     */
    public function checkOtpCodeExpirationByAdminId(int $adminId): bool;
}
