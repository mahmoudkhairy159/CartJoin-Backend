<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;

interface MerchantLifecycleRepositoryInterface
{
    public function created(Tenant $tenant): void;

    public function activeChanged(Tenant $tenant): void;

    public function deleting(Tenant $tenant): void;

    public function deleted(Tenant $tenant): void;

    public function modeChanged(TenantSetting $setting): void;

    public function ownerAccess(int $tenantId, int $tenantAdminId): void;

    public function provisioned(int $tenantId, int $applicationId, int $mode): void;

    public function batch(?int $tenantId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $asOf, int $afterId, int $limit): array;

    public function summaries(array $tenantIds, CarbonImmutable $asOf): array;

    public function coverage(?int $tenantId, CarbonImmutable $asOf, ?CarbonImmutable $from = null): array;
}
