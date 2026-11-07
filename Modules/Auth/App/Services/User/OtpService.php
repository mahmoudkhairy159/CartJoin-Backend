<?php

namespace Modules\Auth\App\Services\User;

use Modules\Auth\App\Contracts\User\OtpServiceInterface;
use App\Support\CoreConfigValue;
use Modules\Auth\App\Enums\OtpPurpose;
use Modules\User\App\Models\OTP;
use Modules\User\App\Repositories\OtpRepository;

class OtpService implements OtpServiceInterface
{
    public function __construct(
        protected OtpRepository $otpRepository
    ) {}

    public function issueOtp(int $userId, int $purpose, ?string $targetPhone = null): ?OTP
    {
        $existingOtp = $purpose === OtpPurpose::PasswordReset->value
            ? $this->otpRepository->getLatestActiveOtpAnyTargetPhone($userId, $purpose)
            : $this->otpRepository->getLatestActiveOtp($userId, $purpose, $targetPhone);

        if ($existingOtp) {
            return null;
        }

        if ($purpose === OtpPurpose::PasswordReset->value) {
            $this->otpRepository->deleteByPurposeAnyTargetPhone($userId, $purpose);
        } else {
            $this->otpRepository->deleteByPurposeAndTargetPhone($userId, $purpose, $targetPhone);
        }

        return $this->otpRepository->storeOtp(
            $userId,
            (string) random_int(100000, 999999),
            now()->addMinutes(CoreConfigValue::int('auth_user_otp_ttl_minutes', (int) config('user_auth.user.otp_ttl_minutes', 5))),
            $purpose,
            $targetPhone,
            CoreConfigValue::int('auth_user_otp_max_attempts', (int) config('user_auth.user.otp_max_attempts', 5))
        );
    }

    public function resendOtp(int $userId, int $purpose, ?string $targetPhone = null): ?OTP
    {
        $latestOtp = $purpose === OtpPurpose::PasswordReset->value
            ? $this->otpRepository->getLatestActiveOtpAnyTargetPhone($userId, $purpose)
            : $this->otpRepository->getLatestActiveOtp($userId, $purpose, $targetPhone);

        if ($latestOtp) {
            return null;
        }

        if ($purpose === OtpPurpose::PasswordReset->value) {
            $this->otpRepository->deleteByPurposeAnyTargetPhone($userId, $purpose);
        } else {
            $this->otpRepository->deleteByPurposeAndTargetPhone($userId, $purpose, $targetPhone);
        }

        return $this->otpRepository->storeOtp(
            $userId,
            (string) random_int(100000, 999999),
            now()->addMinutes(CoreConfigValue::int('auth_user_otp_ttl_minutes', (int) config('user_auth.user.otp_ttl_minutes', 5))),
            $purpose,
            $targetPhone,
            CoreConfigValue::int('auth_user_otp_max_attempts', (int) config('user_auth.user.otp_max_attempts', 5))
        );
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
