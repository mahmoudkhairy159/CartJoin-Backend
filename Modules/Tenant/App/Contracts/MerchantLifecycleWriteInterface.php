<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

interface MerchantLifecycleWriteInterface
{
    public function ownerAccess(int $tenantId, int $tenantAdminId): void;

    public function provisioned(int $tenantId, int $applicationId, int $mode): void;
}
