<?php

declare(strict_types=1);

namespace Modules\Admin\App\Contracts;

interface PasswordResetServiceInterface
{
    /**
     * Send forgot password OTP
     *
     * @param string $email
     * @return bool
     * @throws \Exception
     */
    public function sendForgotPasswordOtp(string $email): bool;

    /**
     * Resend OTP code
     *
     * @param string $email
     * @return bool
     * @throws \Exception
     */
    public function resendOtpCode(string $email): bool;

    /**
     * Reset password with OTP verification
     *
     * @param string $email
     * @param string $password
     * @param string $otpCode
     * @return bool
     * @throws \Exception
     */
    public function resetPassword(string $email, string $password, string $otpCode): bool;

    /**
     * Verify OTP code
     *
     * @param string $email
     * @param string $otpCode
     * @return bool
     * @throws \Exception
     */
    public function verifyOtpCode(string $email, string $otpCode): bool;

    /**
     * Check if admin has active (non-expired) OTP code
     *
     * @param int $adminId
     * @return bool
     */
    public function checkOtpCodeExpirationByAdminId(int $adminId): bool;
}
