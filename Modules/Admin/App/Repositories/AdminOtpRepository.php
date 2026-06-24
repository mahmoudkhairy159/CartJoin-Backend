<?php

declare(strict_types=1);

namespace Modules\Admin\App\Repositories;

use Carbon\Carbon;
use Modules\Admin\App\Models\AdminOTP;
use Prettus\Repository\Eloquent\BaseRepository;

class AdminOtpRepository extends BaseRepository
{
    /**
     * Specify Model class name
     */
    public function model(): string
    {
        return AdminOTP::class;
    }

    /**
     * Store OTP for admin
     */
    public function storeOtp(int $adminId, string $otp, Carbon $expiresAt): AdminOTP
    {
        return $this->create([
            'admin_id' => $adminId,
            'otp' => $otp,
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
     * Check if admin has valid OTP
     */
    public function checkOtpCodeExpirationByAdminId(int $adminId): bool
    {
        $this->deleteExpired();

        return $this->model::where('admin_id', $adminId)
            ->where('expires_at', '>', now())
            ->exists();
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

    /**
     * Validate OTP code for admin
     */
    public function validateOtpCode(int $adminId, string $otpCode): bool
    {
        $this->deleteExpired();

        return $this->model::where('admin_id', $adminId)
            ->where('otp', $otpCode)
            ->where('expires_at', '>', now())
            ->exists();
    }
}
