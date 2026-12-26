<?php

declare(strict_types=1);

namespace Modules\User\App\Contracts;

use Carbon\CarbonInterface;
use Modules\User\App\Models\OTP;

interface OtpRepositoryInterface
{
    public function storeOtp(
        int $userId,
        string $otp,
        CarbonInterface $expiresAt,
        int $purpose,
        ?string $targetPhone,
        int $maxAttempts
    ): OTP;

    public function deleteByPurposeAndTargetPhone(int $userId, int $purpose, ?string $targetPhone): void;

    public function deleteByPurposeAnyTargetPhone(int $userId, int $purpose): void;

    public function issuedSince(
        int $userId,
        int $purpose,
        ?string $targetPhone,
        bool $anyTargetPhone,
        CarbonInterface $since,
    ): bool;

    public function getLatestActiveOtp(int $userId, int $purpose, ?string $targetPhone = null): ?OTP;

    public function getLatestActiveOtpAnyTargetPhone(int $userId, int $purpose): ?OTP;

    public function getOtpForVerification(int $userId, string $otpCode, int $purpose, ?string $targetPhone = null): ?OTP;

    public function getOtpForVerificationAnyTargetPhone(int $userId, string $otpCode, int $purpose): ?OTP;

    public function incrementAttempts(OTP $otp): void;

    public function consume(OTP $otp): bool;

    public function deleteAllByUserId(int $userId): void;

    public function deleteByPurpose(int $userId, int $purpose): void;
}
