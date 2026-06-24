<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts\User;

use Modules\User\App\Models\OTP;

/**
 * Delegates to Modules\User\App\Contracts\OtpServiceInterface.
 * Declared here so the Auth module can type-hint against its own namespace.
 */
interface OtpServiceInterface
{
    public function issueOtp(int $userId, string $purpose, ?string $targetPhone = null): ?OTP;

    public function resendOtp(int $userId, string $purpose, ?string $targetPhone = null): ?OTP;

    /** Check validity without consuming the OTP. */
    public function checkOtp(int $userId, string $otpCode, string $purpose, ?string $targetPhone = null): bool;

    public function verifyOtp(int $userId, string $otpCode, string $purpose, ?string $targetPhone = null): bool;

    public function getLatestActiveOtp(int $userId, string $purpose, ?string $targetPhone = null): ?OTP;

    public function deleteAllByUserId(int $userId): void;

    public function deleteByPurpose(int $userId, string $purpose): void;
}
