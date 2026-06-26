<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\Tenant;

use Exception;
use Illuminate\Support\Str;
use Modules\Auth\App\Contracts\Tenant\PasswordResetServiceInterface;
use Modules\TenantAdmin\App\Repositories\TenantAdminRepository;
use Modules\TenantAdmin\App\Traits\TenantAdminOtpTrait;

class PasswordResetService implements PasswordResetServiceInterface
{
    use TenantAdminOtpTrait;

    public function __construct(
        private readonly TenantAdminRepository $tenantAdminRepository
    ) {}

    /** @throws Exception */
    public function sendForgotPasswordOtp(string $email): bool
    {
        $admin = $this->tenantAdminRepository->where('email', $email)->first();

        if (! $admin) {
            throw new Exception(__('auth::app.tenant.forgotPassword.not_found'), 404);
        }

        $this->checkAndSendOtpCode($admin);

        return true;
    }

    /** @throws Exception */
    public function resendOtpCode(string $email): bool
    {
        $admin = $this->tenantAdminRepository->where('email', $email)->first();

        if (! $admin) {
            throw new Exception(__('auth::app.tenant.forgotPassword.not_found'), 404);
        }

        $resent = $this->resendOtpCode($admin);

        if (! $resent) {
            throw new Exception(__('auth::app.tenant.otp.cant_resend_otp_code'), 400);
        }

        return true;
    }

    /** @throws Exception */
    public function resetPassword(string $email, string $password, string $otpCode): bool
    {
        $admin = $this->tenantAdminRepository->where('email', $email)->first();

        if (! $admin) {
            throw new Exception(__('auth::app.tenant.forgotPassword.admin_not_found'), 404);
        }

        if (! $this->isValidOtpCode($admin, $otpCode)) {
            throw new Exception(__('auth::app.tenant.otp.invalid_otp'), 400);
        }

        $status = $admin->forceFill([
            'password'       => $password,
            'remember_token' => Str::random(60),
        ])->save();

        if ($status) {
            $this->deleteAllOtps($admin->id);

            return true;
        }

        throw new Exception(__('auth::app.tenant.resetPassword.reset-failed'), 400);
    }

    /** @throws Exception */
    public function verifyOtpCode(string $email, string $otpCode): bool
    {
        $admin = $this->tenantAdminRepository->where('email', $email)->first();

        if (! $admin) {
            throw new Exception(__('auth::app.tenant.forgotPassword.admin_not_found'), 404);
        }

        if (! $this->isValidOtpCode($admin, $otpCode)) {
            throw new Exception(__('auth::app.tenant.otp.invalid_otp'), 400);
        }

        return true;
    }

    public function checkOtpCodeExpiration(int $tenantAdminId): bool
    {
        return $this->checkOtpCodeExpirationByTenantAdminId($tenantAdminId);
    }
}
