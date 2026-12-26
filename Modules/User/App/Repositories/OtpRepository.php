<?php

declare(strict_types=1);

namespace Modules\User\App\Repositories;

use Carbon\CarbonInterface;
use Modules\Auth\App\Support\OtpHash;
use Modules\User\App\Contracts\OtpRepositoryInterface;
use Modules\User\App\Models\OTP;
use Prettus\Repository\Eloquent\BaseRepository;

class OtpRepository extends BaseRepository implements OtpRepositoryInterface
{
    public function model()
    {
        return OTP::class;
    }

    /**
     * SEC-006 — only the HMAC of the code is persisted; the plaintext exists
     * solely at generation/delivery time.
     */
    public function storeOtp(
        int $userId,
        string $otp,
        CarbonInterface $expiresAt,
        int $purpose,
        ?string $targetPhone,
        int $maxAttempts
    ): OTP {
        return $this->model::create([
            'user_id' => $userId,
            'otp' => OtpHash::make($otp),
            'purpose' => $purpose,
            'target_phone' => $targetPhone,
            'attempts' => 0,
            'max_attempts' => $maxAttempts,
            'expires_at' => $expiresAt,
        ]);
    }

    public function deleteByPurposeAndTargetPhone(int $userId, int $purpose, ?string $targetPhone): void
    {
        $this->model::where('user_id', $userId)
            ->where('purpose', $purpose)
            ->where('target_phone', $targetPhone)
            ->delete();
    }

    public function deleteByPurposeAnyTargetPhone(int $userId, int $purpose): void
    {
        $this->model::where('user_id', $userId)
            ->where('purpose', $purpose)
            ->delete();
    }

    public function issuedSince(
        int $userId,
        int $purpose,
        ?string $targetPhone,
        bool $anyTargetPhone,
        CarbonInterface $since,
    ): bool {
        $query = $this->model->where('user_id', $userId)
            ->where('purpose', $purpose)
            ->where('created_at', '>', $since);

        if (! $anyTargetPhone) {
            $query->where('target_phone', $targetPhone);
        }

        return $query->exists();
    }

    public function getLatestActiveOtp(int $userId, int $purpose, ?string $targetPhone = null): ?OTP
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

    public function getLatestActiveOtpAnyTargetPhone(int $userId, int $purpose): ?OTP
    {
        return $this->model->where('user_id', $userId)
            ->where('purpose', $purpose)
            ->where('expires_at', '>', now())
            ->whereNull('consumed_at')
            ->whereColumn('attempts', '<', 'max_attempts')
            ->orderBy('created_at', 'desc')
            ->first();
    }

    public function getOtpForVerification(int $userId, string $otpCode, int $purpose, ?string $targetPhone = null): ?OTP
    {
        return $this->model->where('user_id', $userId)
            ->where('otp', OtpHash::make($otpCode))
            ->where('purpose', $purpose)
            ->where('target_phone', $targetPhone)
            ->where('expires_at', '>', now())
            ->whereNull('consumed_at')
            ->whereColumn('attempts', '<', 'max_attempts')
            ->orderBy('created_at', 'desc')
            ->first();
    }

    public function getOtpForVerificationAnyTargetPhone(int $userId, string $otpCode, int $purpose): ?OTP
    {
        return $this->model->where('user_id', $userId)
            ->where('otp', OtpHash::make($otpCode))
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

    public function consume(OTP $otp): bool
    {
        return $this->model->newQuery()->whereKey($otp->id)->whereNull('consumed_at')
            ->where('expires_at', '>', now())->whereColumn('attempts', '<', 'max_attempts')
            ->update(['consumed_at' => now()]) === 1;
    }

    public function deleteAllByUserId(int $userId): void
    {
        $this->model::where('user_id', $userId)->delete();
    }

    public function deleteByPurpose(int $userId, int $purpose): void
    {
        $this->model::where('user_id', $userId)->where('purpose', $purpose)->delete();
    }
}
