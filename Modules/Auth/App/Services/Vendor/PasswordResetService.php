<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\Vendor;

use Exception;
use Illuminate\Support\Str;
use Modules\Auth\App\Contracts\Vendor\PasswordResetServiceInterface;
use Modules\Auth\App\Traits\VendorAdminOtpTrait;
use Modules\VendorAdmin\App\Repositories\VendorAdminRepository;

class PasswordResetService implements PasswordResetServiceInterface
{
    use VendorAdminOtpTrait;

    public function __construct(
        private readonly VendorAdminRepository $vendorAdminRepository
    ) {}

    /**
     * @throws Exception
     */
    public function sendForgotPasswordOtp(string $email): bool
    {
        $vendorAdmin = $this->vendorAdminRepository->findByEmail($email);

        if (! $vendorAdmin) {
            throw new Exception(__('auth::app.vendor.forgotPassword.not_found'), 404);
        }

        $this->checkAndSendVendorResetPasswordOtp($vendorAdmin);

        return true;
    }

    /**
     * @throws Exception
     */
    public function resendOtpCode(string $email): bool
    {
        $vendorAdmin = $this->vendorAdminRepository->findByEmail($email);

        if (! $vendorAdmin) {
            throw new Exception(__('auth::app.vendor.forgotPassword.not_found'), 404);
        }

        $resent = $this->resendVendorOtp($vendorAdmin);

        if (! $resent) {
            throw new Exception(__('auth::app.vendor.otp.cant_resend_otp_code'), 400);
        }

        return true;
    }

    /**
     * @throws Exception
     */
    public function resetPassword(string $email, string $password, string $otpCode): bool
    {
        $vendorAdmin = $this->vendorAdminRepository->findByEmail($email);

        if (! $vendorAdmin) {
            throw new Exception(__('auth::app.vendor.forgotPassword.admin_not_found'), 404);
        }

        if (! $this->isValidVendorOtpCode($vendorAdmin, $otpCode)) {
            throw new Exception(__('auth::app.vendor.otp.invalid_otp'), 400);
        }

        $status = $vendorAdmin->forceFill([
            'password' => $password,
            'remember_token' => Str::random(60),
        ])->save();

        if ($status) {
            $this->deleteAllVendorOtps($vendorAdmin->id);

            return true;
        }

        throw new Exception(__('auth::app.vendor.resetPassword.reset-failed'), 400);
    }

    /**
     * @throws Exception
     */
    public function verifyOtpCode(string $email, string $otpCode): bool
    {
        $vendorAdmin = $this->vendorAdminRepository->findByEmail($email);

        if (! $vendorAdmin) {
            throw new Exception(__('auth::app.vendor.forgotPassword.admin_not_found'), 404);
        }

        if (! $this->isValidVendorOtpCode($vendorAdmin, $otpCode)) {
            throw new Exception(__('auth::app.vendor.otp.invalid_otp'), 400);
        }

        return true;
    }

    public function checkOtpCodeExpiration(int $vendorAdminId): bool
    {
        return $this->checkVendorOtpCodeExpirationByVendorAdminId($vendorAdminId);
    }

    /**
     * Return true when an active (non-expired) OTP exists for the vendor admin
     * identified by email. Keeps the controller out of the DB layer.
     */
    public function hasActiveOtpByEmail(string $email): bool
    {
        $vendorAdmin = $this->vendorAdminRepository->findByEmail($email);

        if (! $vendorAdmin) {
            return false;
        }

        return $this->checkVendorOtpCodeExpirationByVendorAdminId($vendorAdmin->id);
    }
}
