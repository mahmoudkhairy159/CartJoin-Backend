<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

use Modules\TenantAdmin\App\Models\TenantAdmin;

interface TenantOwnershipTransferInterface
{
    public function pending(int $tenantId, TenantAdmin $actor): ?array;

    public function request(int $tenantId, TenantAdmin $actor, int $targetId, string $reason, string $password): array;

    public function accept(int $tenantId, TenantAdmin $actor, int $id, string $password): void;

    public function cancel(int $tenantId, TenantAdmin $actor, int $id): void;
}
