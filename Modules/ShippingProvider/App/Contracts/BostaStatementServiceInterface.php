<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\TenantAdmin\App\Models\TenantAdmin;

interface BostaStatementServiceInterface
{
    public function preview(TenantAdmin $actor, int $bindingId, string $reference, array $rows): array;

    public function import(TenantAdmin $actor, int $bindingId, string $reference, array $rows): array;

    public function recheck(TenantAdmin $actor, int $batchId): array;

    public function paginateAttention(int $tenantId, int $perPage, int $page): LengthAwarePaginator;
}
