<?php

declare(strict_types=1);

namespace Modules\Admin\App\Contracts;

interface AdminOtpRepositoryInterface
{
    public function checkOtpCodeExpirationByAdminId(int $adminId): bool;
}
