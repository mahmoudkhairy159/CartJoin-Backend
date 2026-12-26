<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Tenant\App\Models\Tenant;

interface TenantRepositoryInterface extends CrudRepositoryInterface
{
    public function requireTenant(int $id): Tenant;

    public function existsById(int $id): bool;

    public function lifecycleTenant(int $tenantId, bool $lock = false): Tenant;

    public function findByProvisioningKey(string $key): ?Tenant;

    public function provisioningConflicts(array $data): array;

    public function retainedData(int $tenantId): array;

    public function revokeTenantStaffSessions(int $tenantId): void;

    public function isActiveOwner(int $tenantId, int $ownerId): bool;

    public function deleteEmptyTenant(Tenant $tenant): void;

    public function getTenantsCountForExport(array $filters = []): int;

    public function saveLifecycle(Tenant $tenant, array $changes): void;
}
