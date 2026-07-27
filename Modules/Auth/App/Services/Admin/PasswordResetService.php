<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\Admin;

use Exception;
use Illuminate\Support\Str;
use Modules\Admin\App\Repositories\AdminOtpRepository;
use Modules\Admin\App\Repositories\AdminRepository;
use Modules\Auth\App\Contracts\Admin\PasswordResetServiceInterface;
use Modules\Auth\App\Traits\AdminOtpTrait;

class PasswordResetService implements PasswordResetServiceInterface
{
    use AdminOtpTrait;

    public function __construct(
        private readonly AdminRepository $adminRepository,
        private readonly AdminOtpRepository $adminOtpRepository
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

        $resent = $this->resendResetOtp($admin);

        if (! $resent) {
            throw new Exception(__('auth::app.admin.otp.cant_resend_otp_code'), 400);
        }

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

        $status = $this->adminRepository->updatePassword($admin->id, $password, Str::random(60));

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

    /**
     * Return true when an active (non-expired) OTP exists for the admin
     * identified by email. Resolves the admin through the repository so the
     * controller never reaches into the DB layer directly.
     */
    public function hasActiveOtpByEmail(string $email): bool
    {
        $admin = $this->adminRepository->findByEmail($email);

        if (! $admin) {
            return false;
        }

        return $this->adminOtpRepository->checkOtpCodeExpirationByAdminId($admin->id);
    }
}
