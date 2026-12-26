<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

use Carbon\Carbon;
use Modules\TenantAdmin\App\Models\TenantOTP;

interface TenantOtpRepositoryInterface
{
    public function storeOtp(int $tenantAdminId, #[\SensitiveParameter] string $otp, Carbon $expiresAt): TenantOTP;

    public function getByTenantAdminId(int $tenantAdminId): ?TenantOTP;

    public function checkOtpCodeExpirationByTenantAdminId(int $tenantAdminId): bool;

    public function incrementAttempts(TenantOTP $otp): void;

    public function deleteAllByTenantAdminId(int $tenantAdminId): void;
}
