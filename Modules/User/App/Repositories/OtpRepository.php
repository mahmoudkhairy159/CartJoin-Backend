<?php

declare(strict_types=1);

namespace Modules\User\App\Repositories;

use Carbon\CarbonInterface;
use Modules\User\App\Models\OTP;
use Prettus\Repository\Eloquent\BaseRepository;

class OtpRepository extends BaseRepository
{
    public function model()
    {
        return OTP::class;
    }

    public function storeOtp(
        int $userId,
        string $otp,
        CarbonInterface $expiresAt,
        string $purpose,
        ?string $targetPhone,
        int $maxAttempts
    ): OTP {
        return $this->model::create([
            'user_id' => $userId,
            'otp' => $otp,
            'purpose' => $purpose,
            'target_phone' => $targetPhone,
            'attempts' => 0,
            'max_attempts' => $maxAttempts,
            'expires_at' => $expiresAt,
        ]);
    }

    public function deleteByPurposeAndTargetPhone(int $userId, string $purpose, ?string $targetPhone): void
    {
        $this->model::where('user_id', $userId)
            ->where('purpose', $purpose)
            ->where('target_phone', $targetPhone)
            ->delete();
    }

    public function deleteByPurposeAnyTargetPhone(int $userId, string $purpose): void
    {
        $this->model::where('user_id', $userId)
            ->where('purpose', $purpose)
            ->delete();
    }

    public function getLatestActiveOtp(int $userId, string $purpose, ?string $targetPhone = null): ?OTP
    {
        return $this->model->where('user_id', $userId)
            ->where('purpose', $purpose)
            ->where('target_phone', $targetPhone)
            ->where('expires_at', '>', now())
            ->whereNull('consumed_at')
            ->whereColumn('attempts', '<', 'max_attempts')
            ->orderBy('created_at', 'desc')
            ->first();
    }

    public function getLatestActiveOtpAnyTargetPhone(int $userId, string $purpose): ?OTP
    {
        return $this->model->where('user_id', $userId)
            ->where('purpose', $purpose)
            ->where('expires_at', '>', now())
            ->whereNull('consumed_at')
            ->whereColumn('attempts', '<', 'max_attempts')
            ->orderBy('created_at', 'desc')
            ->first();
    }

    public function getOtpForVerification(int $userId, string $otpCode, string $purpose, ?string $targetPhone = null): ?OTP
    {
        return $this->model->where('user_id', $userId)
            ->where('otp', $otpCode)
            ->where('purpose', $purpose)
            ->where('target_phone', $targetPhone)
            ->where('expires_at', '>', now())
            ->whereNull('consumed_at')
            ->whereColumn('attempts', '<', 'max_attempts')
            ->orderBy('created_at', 'desc')
            ->first();
    }

    public function getOtpForVerificationAnyTargetPhone(int $userId, string $otpCode, string $purpose): ?OTP
    {
        return $this->model->where('user_id', $userId)
            ->where('otp', $otpCode)
            ->where('purpose', $purpose)
            ->where('expires_at', '>', now())
            ->whereNull('consumed_at')
            ->whereColumn('attempts', '<', 'max_attempts')
            ->orderBy('created_at', 'desc')
            ->first();
    }

    public function incrementAttempts(OTP $otp): void
    {
        $otp->increment('attempts');
    }

    public function consume(OTP $otp): void
    {
        $otp->update(['consumed_at' => now()]);
    }

    public function deleteAllByUserId(int $userId): void
    {
        $this->model::where('user_id', $userId)->delete();
    }

    public function deleteByPurpose(int $userId, string $purpose): void
    {
        $this->model::where('user_id', $userId)->where('purpose', $purpose)->delete();
    }
}
