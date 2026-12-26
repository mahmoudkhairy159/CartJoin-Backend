<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantOwnershipTransfer;

interface TenantOwnershipTransferRepositoryInterface
{
    public function pending(int $tenantId): Builder;

    public function eligible(int $tenantId, int $id): TenantAdmin;

    public function request(int $tenantId, int $from, int $to, string $reason): TenantOwnershipTransfer;
}
