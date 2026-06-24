<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\Vendor;

/**
 * OTP service contract for vendor admins.
 * Mirrors the User OTP interface; implement once the Vendor module is ready.
 */
interface OtpServiceInterface
{
    public function issueOtp(int $vendorAdminId, string $purpose, ?string $targetPhone = null): mixed;

    public function resendOtp(int $vendorAdminId, string $purpose, ?string $targetPhone = null): mixed;

    /** Check validity without consuming the OTP. */
    public function checkOtp(int $vendorAdminId, string $otpCode, string $purpose, ?string $targetPhone = null): bool;

    public function verifyOtp(int $vendorAdminId, string $otpCode, string $purpose, ?string $targetPhone = null): bool;

    public function deleteAllByVendorAdminId(int $vendorAdminId): void;

    public function deleteByPurpose(int $vendorAdminId, string $purpose): void;
}
