<?php

declare(strict_types=1);

namespace Modules\Auth\App\Traits;

use Carbon\Carbon;
use Illuminate\Notifications\Notification;
use Modules\Auth\App\Notifications\Vendor\SendVendorAdminResetPasswordOtpNotification;
use Modules\VendorAdmin\App\Repositories\VendorAdminOtpRepository;

/**
 * Vendor-admin OTP adapter over the generic {@see OtpDispatchTrait}.
 *
 * Only the per-guard concerns live here: which repository to resolve and which
 * notification to dispatch. All generate/store/resend/validate/purge logic
 * comes from the trait.
 */
trait VendorAdminOtpTrait
{
    use OtpDispatchTrait;

    private function vendorOtpRepository(): VendorAdminOtpRepository
    {
        return app(VendorAdminOtpRepository::class);
    }

    public function storeOtpRecord(int $ownerId, string $code, Carbon $expiry): void
    {
        $this->vendorOtpRepository()->storeOtp($ownerId, $code, $expiry);
    }

    public function getLatestOtpRecord(int $ownerId): ?object
    {
        return $this->vendorOtpRepository()->getByVendorAdminId($ownerId);
    }

    public function hasValidOtpRecord(int $ownerId): bool
    {
        return $this->vendorOtpRepository()->checkOtpCodeExpirationByVendorAdminId($ownerId);
    }

    public function deleteAllOtpRecords(int $ownerId): void
    {
        $this->vendorOtpRepository()->deleteAllByVendorAdminId($ownerId);
    }

    public function otpResetNotification(string $code): Notification
    {
        return new SendVendorAdminResetPasswordOtpNotification($code);
    }

    public function incrementOtpAttempts(object $otp): void
    {
        $this->vendorOtpRepository()->incrementAttempts($otp);
    }

    // ----- Public API kept compatible with existing callers ------------------

    public function checkAndSendVendorResetPasswordOtp($vendorAdmin): string
    {
        return $this->dispatchResetOtp($vendorAdmin);
    }

    public function resendVendorOtp($vendorAdmin): bool
    {
        return $this->resendResetOtp($vendorAdmin);
    }

    public function isValidVendorOtpCode($vendorAdmin, string $otpCode): bool
    {
        return $this->isValidDispatchOtpCode($vendorAdmin, $otpCode);
    }

    public function checkVendorOtpCodeExpirationByVendorAdminId(int $vendorAdminId): bool
    {
        return $this->hasActiveDispatchOtp($vendorAdminId);
    }

    public function deleteAllVendorOtps(int $vendorAdminId): void
    {
        $this->purgeDispatchOtps($vendorAdminId);
    }
}
