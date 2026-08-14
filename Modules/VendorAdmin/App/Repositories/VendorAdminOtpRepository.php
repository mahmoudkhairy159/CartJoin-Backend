<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Repositories;

use Carbon\Carbon;
use Modules\Auth\App\Support\OtpHash;
use Modules\VendorAdmin\App\Models\VendorAdminOtp;
use Prettus\Repository\Eloquent\BaseRepository;

class VendorAdminOtpRepository extends BaseRepository
{
    public function model(): string
    {
        return VendorAdminOtp::class;
    }

    /**
     * SEC-006 — only the HMAC of the code is persisted; the plaintext exists
     * solely at generation/delivery time.
     */
    public function storeOtp(int $vendorAdminId, string $otp, Carbon $expiresAt): VendorAdminOtp
    {
        return $this->model::create([
            'vendor_admin_id' => $vendorAdminId,
            'otp' => OtpHash::make($otp),
            'type' => 'reset',
            'expires_at' => $expiresAt,
        ]);
    }

    public function getByVendorAdminId(int $vendorAdminId): ?VendorAdminOtp
    {
        $this->deleteExpired();

        return $this->model::where('vendor_admin_id', $vendorAdminId)->latest()->first();
    }

    /**
     * SEC-009 — an OTP whose attempts have reached max_attempts no longer
     * counts as active.
     */
    public function checkOtpCodeExpirationByVendorAdminId(int $vendorAdminId): bool
    {
        $this->deleteExpired();

        return $this->model::where('vendor_admin_id', $vendorAdminId)
            ->where('expires_at', '>', now())
            ->whereColumn('attempts', '<', 'max_attempts')
            ->exists();
    }

    /**
     * SEC-009 — atomically record a failed verification attempt.
     */
    public function incrementAttempts(VendorAdminOtp $otp): void
    {
        $otp->increment('attempts');
    }

    public function deleteExpired(): void
    {
        $this->model::where('expires_at', '<', now())->delete();
    }

    public function deleteAllByVendorAdminId(int $vendorAdminId): void
    {
        $this->model::where('vendor_admin_id', $vendorAdminId)->delete();
    }

    public function getValidOtp(int $vendorAdminId): ?VendorAdminOtp
    {
        return $this->model::where('vendor_admin_id', $vendorAdminId)
            ->where('expires_at', '>', now())
            ->orderBy('created_at', 'desc')
            ->first();
    }

}
