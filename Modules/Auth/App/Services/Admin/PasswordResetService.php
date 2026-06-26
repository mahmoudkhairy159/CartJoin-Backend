<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\Admin;

use Carbon\Carbon;
use Exception;
use Illuminate\Support\Str;
use Modules\Admin\App\Repositories\AdminOtpRepository;
use Modules\Admin\App\Repositories\AdminRepository;
use Modules\Auth\App\Contracts\Admin\PasswordResetServiceInterface;
use Modules\Auth\App\Notifications\Admin\SendAdminOtpNotification;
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

        if ($this->adminOtpRepository->getByAdminId($admin->id)) {
            throw new Exception(__('auth::app.admin.otp.cant_resend_otp_code'), 400);
        }

        $otpCode = $this->generateOtp();
        $expiryDateTime = $this->generateOtpExpiryDateTime();

        $this->adminOtpRepository->storeOtp($admin->id, $otpCode, $expiryDateTime);
        $admin->notify(new SendAdminOtpNotification($otpCode));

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

    private function generateOtp(int $length = 6): string
    {
        return (string) rand(pow(10, $length - 1), pow(10, $length) - 1);
    }

    private function generateOtpExpiryDateTime(int $minutes = 5): Carbon
    {
        return now()->addMinutes($minutes);
    }
}
