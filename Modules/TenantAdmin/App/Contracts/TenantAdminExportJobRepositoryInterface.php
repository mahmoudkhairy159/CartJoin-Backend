<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

use Modules\TenantAdmin\App\Enums\TenantAdminExportJobType;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantAdminExportJob;

interface TenantAdminExportJobRepositoryInterface
{
    public function enqueue(array $attributes): TenantAdminExportJob;

    public function findOwned(string $publicId, ?int $requesterId, string $guard, ?int $tenantId): ?TenantAdminExportJob;

    public function lockRunnable(string $publicId, TenantAdminExportJobType $type): ?TenantAdminExportJob;

    public function persist(TenantAdminExportJob $job, array $changes = []): void;

    public function failRunnable(string $publicId, TenantAdminExportJobType $type): void;

    public function eligibleRequester(int $tenantId, int $requesterId): ?TenantAdmin;
}
