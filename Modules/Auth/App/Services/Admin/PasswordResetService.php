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

    /** @throws Exception */
    public function sendForgotPasswordOtp(string $email): bool
    {
        $admin = $this->adminRepository->findByEmail($email);

        if (! $admin) {
            throw new Exception(__('basemodule::app.not-found'), 404);
        }

        $this->checkAndSendResetPasswordOtpCode($admin);

        return true;
    }

    /** @throws Exception */
    public function resendOtpCode(string $email): bool
    {
        $admin = $this->adminRepository->findByEmail($email);

        if (! $admin) {
            throw new Exception(__('basemodule::app.not-found'), 404);
        }

        $resent = $this->resendResetOtp($admin);

        if (! $resent) {
            throw new Exception(__('auth::app.admin.otp.cant_resend_otp_code'), 400);
        }

        return true;
    }

    /** @throws Exception */
    public function resetPassword(string $email, string $password, string $otpCode): bool
    {
        $admin = $this->adminRepository->findByEmail($email);

        if (! $admin) {
            throw new Exception(__('basemodule::app.not-found'), 404);
        }

        if (! $this->isValidOtpCode($admin, $otpCode)) {
            throw new Exception(__('auth::app.admin.otp.invalid_otp'), 400);
        }

        $status = $this->adminRepository->updatePassword($admin->id, $password, Str::random(60));

        if ($status) {
            $this->deleteAllOtps($admin->id);

            return true;
        }

        throw new Exception(__('auth::app.admin.resetPassword.reset-failed'), 400);
    }

    /** @throws Exception */
    public function verifyOtpCode(string $email, string $otpCode): bool
    {
        $admin = $this->adminRepository->findByEmail($email);

        if (! $admin) {
            throw new Exception(__('basemodule::app.not-found'), 404);
        }

        if (! $this->isValidOtpCode($admin, $otpCode)) {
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
