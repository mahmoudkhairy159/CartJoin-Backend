<?php

namespace Modules\Driver\App\Services;

use Modules\Driver\App\Contracts\OtpServiceInterface;
use Modules\Driver\App\Enums\OtpPurpose;
use Modules\Driver\App\Models\DriverOTP;
use Modules\Driver\App\Repositories\OtpRepository;

class OtpService implements OtpServiceInterface
{
    public function __construct(protected OtpRepository $otpRepository) {}

    public function issueOtp(int $driverId, string $purpose, ?string $targetPhone = null): ?DriverOTP
    {
        $existingOtp = $purpose === OtpPurpose::PasswordReset->value
            ? $this->otpRepository->getLatestActiveOtpAnyTargetPhone($driverId, $purpose)
            : $this->otpRepository->getLatestActiveOtp($driverId, $purpose, $targetPhone);
        if ($existingOtp) {
            return null;
        }

        if ($purpose === OtpPurpose::PasswordReset->value) {
            $this->otpRepository->deleteByPurposeAnyTargetPhone($driverId, $purpose);
        } else {
            $this->otpRepository->deleteByPurposeAndTargetPhone($driverId, $purpose, $targetPhone);
        }

        return $this->otpRepository->storeOtp(
            $driverId,
            (string) random_int(100000, 999999),
            now()->addMinutes((int) config('user_auth.driver.otp_ttl_minutes', 5)),
            $purpose,
            $targetPhone,
            (int) config('user_auth.driver.otp_max_attempts', 5)
        );
    }

    public function resendOtp(int $driverId, string $purpose, ?string $targetPhone = null): ?DriverOTP
    {
        $latestOtp = $purpose === OtpPurpose::PasswordReset->value
            ? $this->otpRepository->getLatestActiveOtpAnyTargetPhone($driverId, $purpose)
            : $this->otpRepository->getLatestActiveOtp($driverId, $purpose, $targetPhone);
        if ($latestOtp) {
            return null;
        }

        if ($purpose === OtpPurpose::PasswordReset->value) {
            $this->otpRepository->deleteByPurposeAnyTargetPhone($driverId, $purpose);
        } else {
            $this->otpRepository->deleteByPurposeAndTargetPhone($driverId, $purpose, $targetPhone);
        }

        return $this->otpRepository->storeOtp(
            $driverId,
            (string) random_int(100000, 999999),
            now()->addMinutes((int) config('user_auth.driver.otp_ttl_minutes', 5)),
            $purpose,
            $targetPhone,
            (int) config('user_auth.driver.otp_max_attempts', 5)
        );
    }

    public function checkOtp(int $driverId, string $otpCode, string $purpose, ?string $targetPhone = null): bool
    {
        $otp = $purpose === OtpPurpose::PasswordReset->value
            ? $this->otpRepository->getOtpForVerificationAnyTargetPhone($driverId, $otpCode, $purpose)
            : $this->otpRepository->getOtpForVerification($driverId, $otpCode, $purpose, $targetPhone);

        if (! $otp) {
            $activeOtp = $purpose === OtpPurpose::PasswordReset->value
                ? $this->otpRepository->getLatestActiveOtpAnyTargetPhone($driverId, $purpose)
                : $this->otpRepository->getLatestActiveOtp($driverId, $purpose, $targetPhone);

            if ($activeOtp) {
                $this->otpRepository->incrementAttempts($activeOtp);
            }

            return false;
        }

        return true;
    }

    public function verifyOtp(int $driverId, string $otpCode, string $purpose, ?string $targetPhone = null): bool
    {
        $otp = $purpose === OtpPurpose::PasswordReset->value
            ? $this->otpRepository->getOtpForVerificationAnyTargetPhone($driverId, $otpCode, $purpose)
            : $this->otpRepository->getOtpForVerification($driverId, $otpCode, $purpose, $targetPhone);
        if (! $otp) {
            $activeOtp = $purpose === OtpPurpose::PasswordReset->value
                ? $this->otpRepository->getLatestActiveOtpAnyTargetPhone($driverId, $purpose)
                : $this->otpRepository->getLatestActiveOtp($driverId, $purpose, $targetPhone);
            if ($activeOtp) {
                $this->otpRepository->incrementAttempts($activeOtp);
            }

            return false;
        }

        $this->otpRepository->consume($otp);

        return true;
    }

    public function getLatestActiveOtp(int $driverId, string $purpose, ?string $targetPhone = null): ?DriverOTP
    {
        return $this->otpRepository->getLatestActiveOtp($driverId, $purpose, $targetPhone);
    }

    public function deleteAllByDriverId(int $driverId): void
    {
        $this->otpRepository->deleteAllByDriverId($driverId);
    }

    public function deleteByPurpose(int $driverId, string $purpose): void
    {
        $this->otpRepository->deleteByPurpose($driverId, $purpose);
    }
}
