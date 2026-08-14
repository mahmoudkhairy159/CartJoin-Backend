<?php

declare(strict_types=1);

namespace Modules\Auth\App\Traits;

use Carbon\Carbon;
use Illuminate\Notifications\Notification;
use Modules\Admin\App\Repositories\AdminOtpRepository;
use Modules\Auth\App\Notifications\Admin\SendAdminResetPasswordOtpNotification;

/**
 * Admin OTP adapter over the generic {@see OtpDispatchTrait}.
 *
 * Only the per-guard concerns live here: which repository to resolve and which
 * notification to dispatch. All generate/store/resend/validate/purge logic
 * comes from the trait.
 */
trait AdminOtpTrait
{
    use OtpDispatchTrait;

    private function adminOtpRepository(): AdminOtpRepository
    {
        return app(AdminOtpRepository::class);
    }

    public function storeOtpRecord(int $ownerId, string $code, Carbon $expiry): void
    {
        $this->adminOtpRepository()->storeOtp($ownerId, $code, $expiry);
    }

    public function getLatestOtpRecord(int $ownerId): ?object
    {
        return $this->adminOtpRepository()->getByAdminId($ownerId);
    }

    public function hasValidOtpRecord(int $ownerId): bool
    {
        return $this->adminOtpRepository()->checkOtpCodeExpirationByAdminId($ownerId);
    }

    public function deleteAllOtpRecords(int $ownerId): void
    {
        $this->adminOtpRepository()->deleteAllByAdminId($ownerId);
    }

    public function otpResetNotification(string $code): Notification
    {
        return new SendAdminResetPasswordOtpNotification($code);
    }

    public function incrementOtpAttempts(object $otp): void
    {
        $this->adminOtpRepository()->incrementAttempts($otp);
    }

    // ----- Public API kept compatible with existing callers ------------------

    public function checkAndSendResetPasswordOtpCode($admin): string
    {
        return $this->dispatchResetOtp($admin);
    }

    /**
     * Note: deliberately NOT named resendOtpCode() — the host
     * Admin\PasswordResetService already owns that method name with a
     * (string $email) signature, so the trait would collide. Callers use
     * resendResetOtp() directly via the generic trait.
     */
    public function isValidOtpCode($admin, $otpCode): bool
    {
        return $this->isValidDispatchOtpCode($admin, (string) $otpCode);
    }

    public function checkOtpCodeExpirationByAdminId(int $adminId): bool
    {
        return $this->hasActiveDispatchOtp($adminId);
    }

    public function deleteAllOtps($adminId): void
    {
        $this->purgeDispatchOtps((int) $adminId);
    }
}
