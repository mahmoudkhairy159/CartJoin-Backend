<?php

namespace Modules\Driver\App\Repositories;

use Carbon\CarbonInterface;
use Modules\Driver\App\Models\DriverOTP;
use Prettus\Repository\Eloquent\BaseRepository;

class OtpRepository extends BaseRepository
{
    public function model()
    {
        return DriverOTP::class;
    }

    public function storeOtp(
        int $driverId,
        string $otp,
        CarbonInterface $expiresAt,
        string $purpose,
        ?string $targetPhone,
        int $maxAttempts
    ): DriverOTP {
        return $this->model::create([
            'driver_id' => $driverId,
            'otp' => $otp,
            'purpose' => $purpose,
            'target_phone' => $targetPhone,
            'attempts' => 0,
            'max_attempts' => $maxAttempts,
            'expires_at' => $expiresAt,
        ]);
    }

    public function deleteByPurposeAndTargetPhone(int $driverId, string $purpose, ?string $targetPhone): void
    {
        $this->model::where('driver_id', $driverId)
            ->where('purpose', $purpose)
            ->where('target_phone', $targetPhone)
            ->delete();
    }

    public function deleteByPurposeAnyTargetPhone(int $driverId, string $purpose): void
    {
        $this->model::where('driver_id', $driverId)
            ->where('purpose', $purpose)
            ->delete();
    }

    public function getLatestActiveOtp(int $driverId, string $purpose, ?string $targetPhone = null): ?DriverOTP
    {
        return $this->model->where('driver_id', $driverId)
            ->where('purpose', $purpose)
            ->where('target_phone', $targetPhone)
            ->where('expires_at', '>', now())
            ->whereNull('consumed_at')
            ->whereColumn('attempts', '<', 'max_attempts')
            ->orderBy('created_at', 'desc')
            ->first();
    }

    public function getLatestActiveOtpAnyTargetPhone(int $driverId, string $purpose): ?DriverOTP
    {
        return $this->model->where('driver_id', $driverId)
            ->where('purpose', $purpose)
            ->where('expires_at', '>', now())
            ->whereNull('consumed_at')
            ->whereColumn('attempts', '<', 'max_attempts')
            ->orderBy('created_at', 'desc')
            ->first();
    }

    public function getOtpForVerification(int $driverId, string $otpCode, string $purpose, ?string $targetPhone = null): ?DriverOTP
    {
        return $this->model->where('driver_id', $driverId)
            ->where('otp', $otpCode)
            ->where('purpose', $purpose)
            ->where('target_phone', $targetPhone)
            ->where('expires_at', '>', now())
            ->whereNull('consumed_at')
            ->whereColumn('attempts', '<', 'max_attempts')
            ->orderBy('created_at', 'desc')
            ->first();
    }

    public function getOtpForVerificationAnyTargetPhone(int $driverId, string $otpCode, string $purpose): ?DriverOTP
    {
        return $this->model->where('driver_id', $driverId)
            ->where('otp', $otpCode)
            ->where('purpose', $purpose)
            ->where('expires_at', '>', now())
            ->whereNull('consumed_at')
            ->whereColumn('attempts', '<', 'max_attempts')
            ->orderBy('created_at', 'desc')
            ->first();
    }

    public function incrementAttempts(DriverOTP $otp): void
    {
        $otp->increment('attempts');
    }

    public function consume(DriverOTP $otp): void
    {
        $otp->update(['consumed_at' => now()]);
    }

    public function deleteAllByDriverId(int $driverId): void
    {
        $this->model::where('driver_id', $driverId)->delete();
    }

    public function deleteByPurpose(int $driverId, string $purpose): void
    {
        $this->model::where('driver_id', $driverId)->where('purpose', $purpose)->delete();
    }
}
