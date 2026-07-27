<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\Vendor;

use Exception;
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
     * Generate and email an OTP to the given vendor admin address.
     *
     * REQ-026-002 — enumeration-safe: an unknown identity silently no-ops
     * (returns true without sending) so the caller can return the same
     * "if this account exists..." response for known and unknown identities.
     *
     * @throws Exception
     */
    public function sendForgotPasswordOtp(string $email): bool
    {
        $vendorAdmin = $this->vendorAdminRepository->findByEmail($email);

        if (! $vendorAdmin) {
            return true;
        }

        $this->checkAndSendVendorResetPasswordOtp($vendorAdmin);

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
        $vendorAdmin = $this->vendorAdminRepository->findByEmail($email);

        if (! $vendorAdmin) {
            return true;
        }

        $resent = $this->resendVendorOtp($vendorAdmin);

        if (! $resent) {
            throw new Exception(__('auth::app.vendor.otp.cant_resend_otp_code'), 400);
        }

        return true;
    }

    /**
     * Verify the OTP and set the new password.
     *
     * REQ-026-002 — enumeration-safe: an unknown identity is rejected with the
     * same "invalid OTP" failure as a wrong code, never a distinct 404.
     * REQ-026-005 — the password write now goes through the Vendor Admin
     * repository's `updatePassword()` instead of `forceFill()->save()` on the
     * model, restoring the mandatory Controller→Service→Repository flow.
     *
     * @throws Exception
     */
    public function resetPassword(string $email, string $password, string $otpCode): bool
    {
        $vendorAdmin = $this->vendorAdminRepository->findByEmail($email);

        if (! $vendorAdmin || ! $this->isValidVendorOtpCode($vendorAdmin, $otpCode)) {
            throw new Exception(__('auth::app.vendor.otp.invalid_otp'), 400);
        }

        $status = $this->vendorAdminRepository->updatePassword($vendorAdmin, $password);

        if ($status) {
            $this->deleteAllVendorOtps($vendorAdmin->id);

            return true;
        }

        throw new Exception(__('auth::app.vendor.resetPassword.reset-failed'), 400);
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
        $vendorAdmin = $this->vendorAdminRepository->findByEmail($email);

        if (! $vendorAdmin || ! $this->isValidVendorOtpCode($vendorAdmin, $otpCode)) {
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
