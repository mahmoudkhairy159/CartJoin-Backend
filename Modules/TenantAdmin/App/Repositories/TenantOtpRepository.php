<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\TenantAdmin\App\Models\TenantOTP;

class TenantOtpRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return TenantOTP::class;
    }

    public function storeOtp($tenantAdminId, $otp, $expiresAt)
    {
        return $this->model::create([
            'admin_id' => $tenantAdminId,
            'otp' => $otp,
            'expires_at' => $expiresAt,
        ]);
    }

    public function getByTenantAdminId($tenantAdminId)
    {

        $this->deleteExpired();

        return $this->model::where('admin_id', $tenantAdminId)->latest()->first();
    }

    public function checkOtpCodeExpirationByTenantAdminId($tenantAdminId)
    {
        $this->deleteExpired();

        return $this->model::where('admin_id', $tenantAdminId)->where('expires_at', '>', now())->exists();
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
