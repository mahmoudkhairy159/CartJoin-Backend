<?php

declare(strict_types=1);

namespace Modules\Auth\App\Services\User;

use App\Support\CoreConfigValue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Auth\App\Contracts\User\OtpServiceInterface;
use Modules\Auth\App\DTOs\IssuedUserOtp;
use Modules\Auth\App\Enums\OtpPurpose;
use Modules\User\App\Models\OTP;
use Modules\User\App\Repositories\OtpRepository;

class OtpService implements OtpServiceInterface
{
    public function __construct(
        protected OtpRepository $otpRepository
    ) {}

    public function issueOtp(int $userId, int $purpose, ?string $targetPhone = null): ?IssuedUserOtp
    {
        $isPasswordReset = $purpose === OtpPurpose::PasswordReset->value;
        $lockKey = 'user-otp:'.$userId.':'.$purpose.':'.hash('sha256', $isPasswordReset ? '' : ($targetPhone ?? ''));

        return Cache::lock($lockKey, 10)->get(function () use ($userId, $purpose, $targetPhone, $isPasswordReset) {
            $activeOtp = $isPasswordReset
                ? $this->otpRepository->getLatestActiveOtpAnyTargetPhone($userId, $purpose)
                : $this->otpRepository->getLatestActiveOtp($userId, $purpose, $targetPhone);

            $cooldown = CoreConfigValue::int(
                'auth_user_otp_resend_cooldown_seconds',
                (int) config('user_auth.user.otp_resend_cooldown_seconds', 60)
            );

            if ($activeOtp || ($cooldown > 0 && $this->otpRepository->issuedSince(
                $userId, $purpose, $targetPhone, $isPasswordReset, now()->subSeconds($cooldown)
            ))) {
                return null;
            }

            $minutes = CoreConfigValue::int('auth_user_otp_ttl_minutes', (int) config('user_auth.user.otp_ttl_minutes', 5));
            $maxAttempts = CoreConfigValue::int('auth_user_otp_max_attempts', (int) config('user_auth.user.otp_max_attempts', 5));
            $code = (string) random_int(100000, 999999);

            DB::transaction(function () use ($userId, $purpose, $targetPhone, $isPasswordReset, $minutes, $maxAttempts, $code): void {
                if ($isPasswordReset) {
                    $this->otpRepository->deleteByPurposeAnyTargetPhone($userId, $purpose);
                } else {
                    $this->otpRepository->deleteByPurposeAndTargetPhone($userId, $purpose, $targetPhone);
                }

                $this->otpRepository->storeOtp($userId, $code, now()->addMinutes($minutes), $purpose, $targetPhone, $maxAttempts);
            });

            return new IssuedUserOtp($code, $minutes);
        }) ?: null;
    }

    public function resendOtp(int $userId, int $purpose, ?string $targetPhone = null): ?IssuedUserOtp
    {
        return $this->issueOtp($userId, $purpose, $targetPhone);
    }

    public function checkOtp(int $userId, string $otpCode, int $purpose, ?string $targetPhone = null): bool
    {
        $otp = $purpose === OtpPurpose::PasswordReset->value
            ? $this->otpRepository->getOtpForVerificationAnyTargetPhone($userId, $otpCode, $purpose)
            : $this->otpRepository->getOtpForVerification($userId, $otpCode, $purpose, $targetPhone);

        if (! $otp) {
            $activeOtp = $purpose === OtpPurpose::PasswordReset->value
                ? $this->otpRepository->getLatestActiveOtpAnyTargetPhone($userId, $purpose)
                : $this->otpRepository->getLatestActiveOtp($userId, $purpose, $targetPhone);

            if ($activeOtp) {
                $this->otpRepository->incrementAttempts($activeOtp);
            }

            return false;
        }

        return true;
    }

    public function verifyOtp(int $userId, string $otpCode, int $purpose, ?string $targetPhone = null): bool
    {
        $otp = $purpose === OtpPurpose::PasswordReset->value
            ? $this->otpRepository->getOtpForVerificationAnyTargetPhone($userId, $otpCode, $purpose)
            : $this->otpRepository->getOtpForVerification($userId, $otpCode, $purpose, $targetPhone);

        if (! $otp) {
            $activeOtp = $purpose === OtpPurpose::PasswordReset->value
                ? $this->otpRepository->getLatestActiveOtpAnyTargetPhone($userId, $purpose)
                : $this->otpRepository->getLatestActiveOtp($userId, $purpose, $targetPhone);

            if ($activeOtp) {
                $this->otpRepository->incrementAttempts($activeOtp);
            }

            return false;
        }

        $this->otpRepository->consume($otp);

        return true;
    }

    public function getLatestActiveOtp(int $userId, int $purpose, ?string $targetPhone = null): ?OTP
    {
        return $this->otpRepository->getLatestActiveOtp($userId, $purpose, $targetPhone);
    }

    public function deleteAllByUserId(int $userId): void
    {
        $this->otpRepository->deleteAllByUserId($userId);
    }

    public function deleteByPurpose(int $userId, int $purpose): void
    {
        $this->otpRepository->deleteByPurpose($userId, $purpose);
    }
}
