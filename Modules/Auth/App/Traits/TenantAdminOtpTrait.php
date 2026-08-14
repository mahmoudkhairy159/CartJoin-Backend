<?php

declare(strict_types=1);

namespace Modules\Auth\App\Traits;

use Carbon\Carbon;
use Illuminate\Notifications\Notification;
use Modules\TenantAdmin\App\Notifications\SendTenantAdminOtpNotification;
use Modules\TenantAdmin\App\Repositories\TenantOtpRepository;

/**
 * Tenant-admin OTP adapter over the generic {@see OtpDispatchTrait}.
 *
 * Only the per-guard concerns live here: which repository to resolve and which
 * notification to dispatch. All generate/store/resend/validate/purge logic
 * comes from the trait.
 */
trait TenantAdminOtpTrait
{
    use OtpDispatchTrait;

    private function tenantOtpRepository(): TenantOtpRepository
    {
        return app(TenantOtpRepository::class);
    }

    public function storeOtpRecord(int $ownerId, string $code, Carbon $expiry): void
    {
        $this->tenantOtpRepository()->storeOtp($ownerId, $code, $expiry);
    }

    public function getLatestOtpRecord(int $ownerId): ?object
    {
        return $this->tenantOtpRepository()->getByTenantAdminId($ownerId);
    }

    public function hasValidOtpRecord(int $ownerId): bool
    {
        return $this->tenantOtpRepository()->checkOtpCodeExpirationByTenantAdminId($ownerId);
    }

    public function deleteAllOtpRecords(int $ownerId): void
    {
        $this->tenantOtpRepository()->deleteAllByTenantAdminId($ownerId);
    }

    public function otpResetNotification(string $code): Notification
    {
        return new SendTenantAdminOtpNotification($code);
    }

    public function incrementOtpAttempts(object $otp): void
    {
        $this->tenantOtpRepository()->incrementAttempts($otp);
    }

    // ----- Public API kept compatible with existing callers ------------------

    public function checkAndSendOtpCode($tenantAdmin): string
    {
        return $this->dispatchResetOtp($tenantAdmin);
    }

    /**
     * Note: deliberately NOT named resendOtpCode() — the host
     * Tenant\PasswordResetService already owns that method name with a
     * (string $email) signature, so the trait would collide. Callers use
     * resendResetOtp() directly via the generic trait.
     */
    public function isValidOtpCode($tenantAdmin, $otpCode): bool
    {
        return $this->isValidDispatchOtpCode($tenantAdmin, (string) $otpCode);
    }

    public function checkOtpCodeExpirationByTenantAdminId($tenantAdminId): bool
    {
        return $this->hasActiveDispatchOtp((int) $tenantAdminId);
    }

    public function deleteAllOtps($tenantAdminId): void
    {
        $this->purgeDispatchOtps((int) $tenantAdminId);
    }
}
