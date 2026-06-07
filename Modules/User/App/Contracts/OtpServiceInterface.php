<?php

namespace Modules\User\App\Contracts;

use Modules\User\App\Models\OTP;

interface OtpServiceInterface
{
    public function issueOtp(int $userId, string $purpose, ?string $targetPhone = null): ?OTP;

    public function resendOtp(int $userId, string $purpose, ?string $targetPhone = null): ?OTP;

    /**
     * Check if an OTP is valid without consuming it.
     */
    public function checkOtp(int $userId, string $otpCode, string $purpose, ?string $targetPhone = null): bool;

    public function verifyOtp(int $userId, string $otpCode, string $purpose, ?string $targetPhone = null): bool;

    public function getLatestActiveOtp(int $userId, string $purpose, ?string $targetPhone = null): ?OTP;

    public function deleteAllByUserId(int $userId): void;

    public function deleteByPurpose(int $userId, string $purpose): void;
}
