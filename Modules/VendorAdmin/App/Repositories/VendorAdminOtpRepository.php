<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Repositories;

use Carbon\Carbon;
use Modules\VendorAdmin\App\Models\VendorAdminOtp;
use Prettus\Repository\Eloquent\BaseRepository;

class VendorAdminOtpRepository extends BaseRepository
{
    public function model(): string
    {
        return VendorAdminOtp::class;
    }

    public function storeOtp(int $vendorAdminId, string $otp, Carbon $expiresAt): VendorAdminOtp
    {
        return $this->model::create([
            'vendor_admin_id' => $vendorAdminId,
            'otp' => $otp,
            'type' => 'reset',
            'expires_at' => $expiresAt,
        ]);
    }

    public function getByVendorAdminId(int $vendorAdminId): ?VendorAdminOtp
    {
        $this->deleteExpired();

        return $this->model::where('vendor_admin_id', $vendorAdminId)->latest()->first();
    }

    public function checkOtpCodeExpirationByVendorAdminId(int $vendorAdminId): bool
    {
        $this->deleteExpired();

        return $this->model::where('vendor_admin_id', $vendorAdminId)
            ->where('expires_at', '>', now())
            ->exists();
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

    public function validateOtpCode(int $vendorAdminId, string $otpCode): bool
    {
        $this->deleteExpired();

        return $this->model::where('vendor_admin_id', $vendorAdminId)
            ->where('otp', $otpCode)
            ->where('expires_at', '>', now())
            ->exists();
    }
}
