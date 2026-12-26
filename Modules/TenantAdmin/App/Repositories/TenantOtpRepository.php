<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Repositories;

use Carbon\Carbon;
use Modules\Auth\App\Repositories\Concerns\StoresStaffResetCodes;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\TenantAdmin\App\Contracts\TenantOtpRepositoryInterface;
use Modules\TenantAdmin\App\Models\TenantOTP;

class TenantOtpRepository extends CustomBaseRepository implements TenantOtpRepositoryInterface
{
    /** @use StoresStaffResetCodes<TenantOTP> */
    use StoresStaffResetCodes;

    public function model(): string
    {
        return TenantOTP::class;
    }

    public function storeOtp(int $tenantAdminId, #[\SensitiveParameter] string $otp, Carbon $expiresAt): TenantOTP
    {
        return $this->storeCode(['admin_id' => $tenantAdminId], $otp, $expiresAt);
    }

    public function getByTenantAdminId(int $tenantAdminId): ?TenantOTP
    {
        return $this->latestCode(['admin_id' => $tenantAdminId]);
    }

    public function checkOtpCodeExpirationByTenantAdminId(int $tenantAdminId): bool
    {
        $record = $this->getByTenantAdminId($tenantAdminId);

        return $record !== null && $record->attempts < $record->max_attempts;
    }

    public function incrementAttempts(TenantOTP $otp): void
    {
        $this->recordFailedAttempt($otp);
    }

    public function deleteAllByTenantAdminId(int $tenantAdminId): void
    {
        $this->model->newQuery()->where(['admin_id' => $tenantAdminId])->delete();
    }
}
