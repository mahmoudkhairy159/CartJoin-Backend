<?php

declare(strict_types=1);

namespace Modules\Admin\App\Services;

use Exception;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Contracts\PasswordResetServiceInterface;
use Modules\Admin\App\Repositories\AdminOtpRepository;
use Modules\Admin\App\Repositories\AdminRepository;
use Modules\Admin\App\Traits\AdminOtpTrait;

class PasswordResetService implements PasswordResetServiceInterface
{
    use AdminOtpTrait;

    public function __construct(
        private readonly AdminRepository $adminRepository,
        private readonly AdminOtpRepository $adminOtpRepository
    ) {
    }

    /**
     * Send forgot password OTP
     *
     * @param string $email
     * @return bool
     * @throws Exception
     */
    public function sendForgotPasswordOtp(string $email): bool
    {
        $admin = $this->adminRepository->findByEmail($email);

        if (!$admin) {
            throw new Exception(__('app.not-found'), 404);
        }

        $this->checkAndSendResetPasswordOtpCode($admin);

        return true;
    }

    /**
     * Resend OTP code
     *
     * @param string $email
     * @return bool
     * @throws Exception
     */
    public function resendOtpCode(string $email): bool
    {
        $admin = $this->adminRepository->findByEmail($email);

        if (!$admin) {
            throw new Exception(__('app.not-found'), 404);
        }

        // Check if there's already a valid OTP
        if ($this->adminOtpRepository->getByAdminId($admin->id)) {
            throw new Exception(__('admin::app.auth.otp.cannot_resend_otp_code'), 400);
        }

        // Generate and send new OTP
        $otpCode = $this->generateOtp();
        $expiryDateTime = $this->generateOtpExpiryDateTime();

        $this->adminOtpRepository->storeOtp($admin->id, $otpCode, $expiryDateTime);
        $admin->notify(new \Modules\Admin\App\Notifications\SendAdminOtpNotification($otpCode));

        return true;
    }

    /**
     * Generate OTP code
     *
     * @param int $length
     * @return string
     */
    private function generateOtp(int $length = 6): string
    {
        return (string) rand(pow(10, $length - 1), pow(10, $length) - 1);
    }

    /**
     * Generate OTP expiry datetime
     *
     * @param int $minutes
     * @return \Carbon\Carbon
     */
    private function generateOtpExpiryDateTime(int $minutes = 5): \Carbon\Carbon
    {
        return now()->addMinutes($minutes);
    }

    /**
     * Reset password with OTP verification
     *
     * @param string $email
     * @param string $password
     * @param string $otpCode
     * @return bool
     * @throws Exception
     */
    public function resetPassword(string $email, string $password, string $otpCode): bool
    {
        $admin = $this->adminRepository->findByEmail($email);

        if (!$admin) {
            throw new Exception(__('app.not-found'), 404);
        }

        $isValidOtp = $this->isValidOtpCode($admin, $otpCode);

        if (!$isValidOtp) {
            throw new Exception(__('admin::app.auth.otp.invalid_otp'), 400);
        }
        $status = $this->adminRepository->updatePassword(
            $admin->id,
            $password,
            Str::random(60)
        );

        if ($status) {
            $this->deleteAllOtps($admin->id);
            return true;
        }

        throw new Exception(__('admin::app.auth.resetPassword.reset-failed'), 400);
    }

    /**
     * Verify OTP code
     *
     * @param string $email
     * @param string $otpCode
     * @return bool
     * @throws Exception
     */
    public function verifyOtpCode(string $email, string $otpCode): bool
    {
        $admin = $this->adminRepository->findByEmail($email);

        if (!$admin) {
            throw new Exception(__('app.not-found'), 404);
        }

        $isValidOtp = $this->isValidOtpCode($admin, $otpCode);

        if (!$isValidOtp) {
            throw new Exception(__('admin::app.auth.otp.invalid_otp'), 400);
        }

        return true;
    }
}
