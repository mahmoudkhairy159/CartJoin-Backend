<?php

declare(strict_types=1);

namespace Modules\Admin\App\Contracts;

use Carbon\Carbon;
use Modules\Admin\App\Models\AdminOTP;

interface AdminOtpRepositoryInterface
{
    public function storeOtp(int $adminId, #[\SensitiveParameter] string $otp, Carbon $expiresAt): AdminOTP;

    public function getByAdminId(int $adminId): ?AdminOTP;

    public function checkOtpCodeExpirationByAdminId(int $adminId): bool;

    public function incrementAttempts(AdminOTP $otp): void;

    public function deleteAllByAdminId(int $adminId): void;
}
