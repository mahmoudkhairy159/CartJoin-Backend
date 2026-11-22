<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Contracts;

use Modules\Admin\App\Models\Admin;

interface TenantLifecycleServiceInterface
{
    public function state(int $tenantId): array;

    public function change(int $tenantId, string $action, string $reason, int $expectedVersion, Admin $actor): array;

    public function deletionPreview(int $tenantId): array;

    public function deleteEmptyTenant(int $tenantId, Admin $actor): void;
}
