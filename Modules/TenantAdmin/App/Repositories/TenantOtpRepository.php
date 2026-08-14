<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Repositories;

use Modules\Auth\App\Support\OtpHash;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\TenantAdmin\App\Models\TenantOTP;

class TenantOtpRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return TenantOTP::class;
    }

    /**
     * SEC-006 — only the HMAC of the code is persisted; the plaintext exists
     * solely at generation/delivery time.
     */
    public function storeOtp($tenantAdminId, $otp, $expiresAt)
    {
        return $this->model::create([
            'admin_id' => $tenantAdminId,
            'otp' => OtpHash::make($otp),
            'expires_at' => $expiresAt,
        ]);
    }

    public function getByTenantAdminId($tenantAdminId)
    {

        $this->deleteExpired();

        return $this->model::where('admin_id', $tenantAdminId)->latest()->first();
    }

    /**
     * SEC-009 — an OTP whose attempts have reached max_attempts no longer
     * counts as active.
     */
    public function checkOtpCodeExpirationByTenantAdminId($tenantAdminId)
    {
        $this->deleteExpired();

        return $this->model::where('admin_id', $tenantAdminId)
            ->where('expires_at', '>', now())
            ->whereColumn('attempts', '<', 'max_attempts')
            ->exists();
    }

    /**
     * SEC-009 — atomically record a failed verification attempt.
     */
    public function incrementAttempts(TenantOTP $otp): void
    {
        $otp->increment('attempts');
    }

    public function deleteExpired()
    {
        $this->model::where('expires_at', '<', now())->delete();
    }

    public function deleteAllByTenantAdminId($tenantAdminId)
    {
        $this->model::where('admin_id', $tenantAdminId)->delete();
    }

    public function getValidOtp($tenantAdminId)
    {
        return $this->model->where('admin_id', $tenantAdminId)
            ->where('expires_at', '>', now())
            ->orderBy('created_at', 'desc')
            ->first();
    }
}
