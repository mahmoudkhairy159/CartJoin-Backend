<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\User;

use Modules\Auth\App\DTOs\IssuedUserOtp;
use Modules\User\App\Models\OTP;

interface OtpServiceInterface
{
    public function issueOtp(int $userId, int $purpose, ?string $targetPhone = null): ?IssuedUserOtp;

    public function resendOtp(int $userId, int $purpose, ?string $targetPhone = null): ?IssuedUserOtp;

    /** Check validity without consuming the OTP. */
    public function checkOtp(int $userId, string $otpCode, int $purpose, ?string $targetPhone = null): bool;

    public function verifyOtp(int $userId, string $otpCode, int $purpose, ?string $targetPhone = null): bool;

    public function getLatestActiveOtp(int $userId, int $purpose, ?string $targetPhone = null): ?OTP;

    public function deleteAllByUserId(int $userId): void;

    public function deleteByPurpose(int $userId, int $purpose): void;
}
