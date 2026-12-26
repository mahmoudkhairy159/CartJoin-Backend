<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Repositories;

use Carbon\Carbon;
use Modules\Auth\App\Repositories\Concerns\StoresStaffResetCodes;
use Modules\VendorAdmin\App\Contracts\VendorAdminOtpRepositoryInterface;
use Modules\VendorAdmin\App\Models\VendorAdminOtp;
use Prettus\Repository\Eloquent\BaseRepository;

class VendorAdminOtpRepository extends BaseRepository implements VendorAdminOtpRepositoryInterface
{
    /** @use StoresStaffResetCodes<VendorAdminOtp> */
    use StoresStaffResetCodes;

    public function model(): string
    {
        return VendorAdminOtp::class;
    }

    public function storeOtp(int $vendorAdminId, #[\SensitiveParameter] string $otp, Carbon $expiresAt): VendorAdminOtp
    {
        return $this->storeCode(['vendor_admin_id' => $vendorAdminId, 'type' => 'reset'], $otp, $expiresAt);
    }

    public function getByVendorAdminId(int $vendorAdminId): ?VendorAdminOtp
    {
        return $this->latestCode(['vendor_admin_id' => $vendorAdminId, 'type' => 'reset']);
    }

    public function checkOtpCodeExpirationByVendorAdminId(int $vendorAdminId): bool
    {
        $record = $this->getByVendorAdminId($vendorAdminId);

        return $record !== null && $record->attempts < $record->max_attempts;
    }

    public function incrementAttempts(VendorAdminOtp $otp): void
    {
        $this->recordFailedAttempt($otp);
    }

    public function deleteAllByVendorAdminId(int $vendorAdminId): void
    {
        $this->model->newQuery()->where(['vendor_admin_id' => $vendorAdminId, 'type' => 'reset'])->delete();
    }
}
