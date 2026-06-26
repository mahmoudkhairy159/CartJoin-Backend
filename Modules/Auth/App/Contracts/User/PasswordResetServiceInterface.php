<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\User;

use Modules\User\App\Http\Requests\User\Auth\ResetPasswordRequest;
use Modules\User\App\Models\User;

interface PasswordResetServiceInterface
{
    /**
     * Send a password-reset OTP to the given identity (email or phone).
     *
     * @throws \Exception
     */
    public function sendForgotPasswordOtp(string $identity): bool;

    /**
     * Resend the password-reset OTP.
     *
     * @throws \Exception
     */
    public function resendOtp(string $identity): bool;

    /**
     * Verify the OTP and update the password.
     */
    public function resetPassword(ResetPasswordRequest $request): array;

    /**
     * Check the OTP without consuming it (used before the reset step).
     */
    public function verifyOtp(array $data): array;

    /**
     * Update the authenticated user's password (change-password flow).
     *
     * @throws \Exception
     */
    public function changePassword(User $user, string $oldPassword, string $newPassword): bool;
}
