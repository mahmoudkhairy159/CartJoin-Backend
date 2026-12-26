<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Contracts;

use Carbon\Carbon;
use Modules\VendorAdmin\App\Models\VendorAdminOtp;

interface VendorAdminOtpRepositoryInterface
{
    public function storeOtp(int $vendorAdminId, #[\SensitiveParameter] string $otp, Carbon $expiresAt): VendorAdminOtp;

    public function getByVendorAdminId(int $vendorAdminId): ?VendorAdminOtp;

    public function checkOtpCodeExpirationByVendorAdminId(int $vendorAdminId): bool;

    public function incrementAttempts(VendorAdminOtp $otp): void;

    public function deleteAllByVendorAdminId(int $vendorAdminId): void;
}
