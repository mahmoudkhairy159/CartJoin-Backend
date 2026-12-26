<?php

declare(strict_types=1);

namespace Modules\Admin\App\Repositories;

use Carbon\Carbon;
use Modules\Admin\App\Contracts\AdminOtpRepositoryInterface;
use Modules\Admin\App\Models\AdminOTP;
use Modules\Auth\App\Repositories\Concerns\StoresStaffResetCodes;
use Prettus\Repository\Eloquent\BaseRepository;

class AdminOtpRepository extends BaseRepository implements AdminOtpRepositoryInterface
{
    /** @use StoresStaffResetCodes<AdminOTP> */
    use StoresStaffResetCodes;

    public function model(): string
    {
        return AdminOTP::class;
    }

    public function storeOtp(int $adminId, #[\SensitiveParameter] string $otp, Carbon $expiresAt): AdminOTP
    {
        return $this->storeCode(['admin_id' => $adminId], $otp, $expiresAt);
    }

    public function getByAdminId(int $adminId): ?AdminOTP
    {
        return $this->latestCode(['admin_id' => $adminId]);
    }

    public function checkOtpCodeExpirationByAdminId(int $adminId): bool
    {
        $record = $this->getByAdminId($adminId);

        return $record !== null && $record->attempts < $record->max_attempts;
    }

    public function incrementAttempts(AdminOTP $otp): void
    {
        $this->recordFailedAttempt($otp);
    }

    public function deleteAllByAdminId(int $adminId): void
    {
        $this->model->newQuery()->where(['admin_id' => $adminId])->delete();
    }
}
