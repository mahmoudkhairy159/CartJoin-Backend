<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\Admin;

use Exception;
use Modules\Admin\App\Contracts\AdminOtpRepositoryInterface;
use Modules\Admin\App\Contracts\AdminRepositoryInterface;
use Modules\Auth\App\Contracts\Admin\PasswordResetServiceInterface;
use Modules\Auth\App\Traits\AdminOtpTrait;

class PasswordResetService implements PasswordResetServiceInterface
{
    use AdminOtpTrait;

    public function __construct(
        private readonly AdminRepositoryInterface $adminRepository,
        private readonly AdminOtpRepositoryInterface $adminOtpRepository
    ) {}

    /**
     * Generate and email an OTP to the given admin address.
     *
     * REQ-026-002 — enumeration-safe: an unknown identity silently no-ops
     * (returns true without sending) so the caller can return the same
     * "if this account exists..." response for known and unknown identities.
     *
     * @throws Exception
     */
    public function sendForgotPasswordOtp(string $email): bool
    {
        $admin = $this->adminRepository->findByEmail($email);

        if (! $admin) {
            return true;
        }

        $this->checkAndSendResetPasswordOtpCode($admin);

        return true;
    }

    /**
     * Resend a fresh OTP (only when the previous one has expired).
     *
     * REQ-026-002 — enumeration-safe: an unknown identity silently no-ops.
     *
     * @throws Exception
     */
    public function resendOtpCode(string $email): bool
    {
        $admin = $this->adminRepository->findByEmail($email);

        if (! $admin) {
            return true;
        }

        // SEC-005 — a still-active OTP silently no-ops (same observable
        // result as an unknown identity) instead of throwing a distinct 400
        // that would let a caller confirm the account exists.
        $this->resendResetOtp($admin);

        return true;
    }

    /**
     * Verify the OTP and set the new password.
     *
     * REQ-026-002 — enumeration-safe: an unknown identity is rejected with the
     * same "invalid OTP" failure as a wrong code, never a distinct 404.
     *
     * @throws Exception
     */
    public function resetPassword(string $email, string $password, string $otpCode): bool
    {
        $admin = $this->adminRepository->findByEmail($email);

        if (! $admin || ! $this->isValidOtpCode($admin, $otpCode)) {
            throw new Exception(__('auth::app.admin.otp.invalid_otp'), 400);
        }

        $status = $this->adminRepository->updatePassword($admin->id, $password);

        if ($status) {
            $this->deleteAllOtps($admin->id);

            return true;
        }

        throw new Exception(__('auth::app.admin.resetPassword.reset-failed'), 400);
    }

    /**
     * Verify the OTP without consuming it (used for a two-step reset flow).
     *
     * REQ-026-002 — enumeration-safe: an unknown identity is rejected with the
     * same "invalid OTP" failure as a wrong code, never a distinct 404.
     *
     * @throws Exception
     */
    public function verifyOtpCode(string $email, string $otpCode): bool
    {
        $admin = $this->adminRepository->findByEmail($email);

        if (! $admin || ! $this->isValidOtpCode($admin, $otpCode)) {
            throw new Exception(__('auth::app.admin.otp.invalid_otp'), 400);
        }

        return true;
    }

    public function checkOtpCodeExpirationByAdminId(int $adminId): bool
    {
        return $this->adminOtpRepository->checkOtpCodeExpirationByAdminId($adminId);
    }
}
