<?php

namespace Modules\Driver\App\Contracts;

use Modules\Driver\App\Models\DriverOTP;

interface OtpServiceInterface
{
    public function issueOtp(int $driverId, string $purpose, ?string $targetPhone = null): ?DriverOTP;

    public function resendOtp(int $driverId, string $purpose, ?string $targetPhone = null): ?DriverOTP;

    /**
     * Check if an OTP is valid without consuming it.
     */
    public function checkOtp(int $driverId, string $otpCode, string $purpose, ?string $targetPhone = null): bool;

    public function verifyOtp(int $driverId, string $otpCode, string $purpose, ?string $targetPhone = null): bool;

    public function getLatestActiveOtp(int $driverId, string $purpose, ?string $targetPhone = null): ?DriverOTP;

    public function deleteAllByDriverId(int $driverId): void;

    public function deleteByPurpose(int $driverId, string $purpose): void;
}
