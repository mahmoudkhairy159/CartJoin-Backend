<?php

declare(strict_types=1);

namespace Modules\Admin\App\Repositories;

use Carbon\Carbon;
use Modules\Admin\App\Contracts\AdminOtpRepositoryInterface;
use Modules\Admin\App\Models\AdminOTP;
use Modules\Auth\App\Support\OtpHash;
use Prettus\Repository\Eloquent\BaseRepository;

class AdminOtpRepository extends BaseRepository implements AdminOtpRepositoryInterface
{
    /**
     * Specify Model class name
     */
    public function model(): string
    {
        return AdminOTP::class;
    }

    /**
     * Store OTP for admin. SEC-006 — only the HMAC of the code is persisted;
     * the plaintext exists solely at generation/delivery time.
     */
    public function storeOtp(int $adminId, string $otp, Carbon $expiresAt): AdminOTP
    {
        return $this->create([
            'admin_id' => $adminId,
            'otp' => OtpHash::make($otp),
            'expires_at' => $expiresAt,
        ]);
    }

    /**
     * Get latest OTP by admin ID
     */
    public function getByAdminId(int $adminId): ?AdminOTP
    {
        $this->deleteExpired();

        return $this->model::where('admin_id', $adminId)->latest()->first();
    }

    /**
     * Check if admin has a valid (non-expired, non-exhausted) OTP.
     * SEC-009 — an OTP whose attempts have reached max_attempts no longer
     * counts as active, matching the User guard's existing behavior.
     */
    public function checkOtpCodeExpirationByAdminId(int $adminId): bool
    {
        $this->deleteExpired();

        return $this->model::where('admin_id', $adminId)
            ->where('expires_at', '>', now())
            ->whereColumn('attempts', '<', 'max_attempts')
            ->exists();
    }

    /**
     * SEC-009 — atomically record a failed verification attempt.
     */
    public function incrementAttempts(AdminOTP $otp): void
    {
        $otp->increment('attempts');
    }

    /**
     * Delete expired OTPs
     */
    public function deleteExpired(): void
    {
        $this->model::where('expires_at', '<', now())->delete();
    }

    /**
     * Delete all OTPs for admin
     */
    public function deleteAllByAdminId(int $adminId): void
    {
        $this->model::where('admin_id', $adminId)->delete();
    }

    /**
     * Get valid OTP for admin
     */
    public function getValidOtp(int $adminId): ?AdminOTP
    {
        return $this->model::where('admin_id', $adminId)
            ->where('expires_at', '>', now())
            ->orderBy('created_at', 'desc')
            ->first();
    }
}
