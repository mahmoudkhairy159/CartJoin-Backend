<?php

declare(strict_types=1);

namespace Modules\Auth\App\Traits;

use Carbon\Carbon;
use Illuminate\Notifications\Notification;

/**
 * Generic OTP orchestration for the admin-style guards
 * (admin-api, tenant-api, vendor-api).
 *
 * The three per-guard OTP traits (AdminOtpTrait, TenantAdminOtpTrait,
 * VendorAdminOtpTrait) duplicated the same generate → store → notify →
 * resend → validate → purge pipeline, differing only in the OTP repository
 * class and the notification class. This trait centralises that pipeline.
 *
 * The using class MUST implement the five adapter methods below so the trait
 * stays agnostic of the concrete repository + notification:
 *
 *   - storeOtpRecord(int $ownerId, string $code, Carbon $expiry): void
 *   - getLatestOtpRecord(int $ownerId): ?object
 *   - hasValidOtpRecord(int $ownerId): bool
 *   - deleteAllOtpRecords(int $ownerId): void
 *   - otpResetNotification(string $code): Notification
 *
 * `$ownerId` is always `$notifiable->id` — every admin-style auth model uses
 * an `id` primary key, so the trait can treat the notifiable generically.
 */
trait OtpDispatchTrait
{
    public const OTP_DISPATCH_LENGTH = 6;

    public const OTP_DISPATCH_EXPIRATION_MINUTES = 5;

    private static function generateDispatchOtp(int $length = self::OTP_DISPATCH_LENGTH): string
    {
        return (string) random_int(pow(10, $length - 1), pow(10, $length) - 1);
    }

    private static function generateDispatchOtpExpiry(int $minutes = self::OTP_DISPATCH_EXPIRATION_MINUTES): Carbon
    {
        return now()->addMinutes($minutes);
    }

    /**
     * Send a reset-password OTP if no active one exists yet; otherwise return
     * the code already on file (caller treats the return as informational).
     */
    public function dispatchResetOtp(object $notifiable): string
    {
        $existing = $this->getLatestOtpRecord($notifiable->id);

        if ($existing && $this->hasValidOtpRecord($notifiable->id)) {
            return $existing->otp;
        }

        $code = self::generateDispatchOtp();
        $expiry = self::generateDispatchOtpExpiry();

        $this->storeOtpRecord($notifiable->id, $code, $expiry);
        $notifiable->notify($this->otpResetNotification($code));

        return $code;
    }

    /**
     * Resend a reset-password OTP — only when no (active) OTP is already held.
     */
    public function resendResetOtp(object $notifiable): bool
    {
        if ($this->getLatestOtpRecord($notifiable->id)) {
            return false;
        }

        $code = self::generateDispatchOtp();
        $expiry = self::generateDispatchOtpExpiry();

        $this->storeOtpRecord($notifiable->id, $code, $expiry);
        $notifiable->notify($this->otpResetNotification($code));

        return true;
    }

    public function isValidDispatchOtpCode(object $notifiable, string $code): bool
    {
        $otp = $this->getLatestOtpRecord($notifiable->id);

        // REQ-026-006 — constant-time comparison so OTP verification leaks no
        // timing side-channel. `hash_equals` is PHP's built-in function for
        // secret comparison; both operands are cast to string because the OTP
        // code may be stored as a numeric string.
        return $otp && hash_equals((string) $otp->otp, (string) $code);
    }

    public function hasActiveDispatchOtp(int $ownerId): bool
    {
        return $this->hasValidOtpRecord($ownerId);
    }

    public function purgeDispatchOtps(int $ownerId): void
    {
        $this->deleteAllOtpRecords($ownerId);
    }

    // ----- Adapters the host class MUST implement -----------------------------

    abstract public function storeOtpRecord(int $ownerId, string $code, Carbon $expiry): void;

    abstract public function getLatestOtpRecord(int $ownerId): ?object;

    abstract public function hasValidOtpRecord(int $ownerId): bool;

    abstract public function deleteAllOtpRecords(int $ownerId): void;

    abstract public function otpResetNotification(string $code): Notification;
}
