<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\ShippingProvider\App\Models\BostaRemittanceLine;
use Modules\TenantAdmin\App\Models\TenantAdmin;

interface BostaRemittanceServiceInterface
{
    public function list(TenantAdmin $actor, int $perPage, ?int $lineId = null): LengthAwarePaginator;

    /** @return list<array{id:int, active:bool}> */
    public function bindings(TenantAdmin $actor): array;

    /** @return list<array{line: BostaRemittanceLine, replayed: bool}> */
    public function import(TenantAdmin $actor, int $bindingId, array $rows): array;

    public function retry(TenantAdmin $actor, int $id): BostaRemittanceLine;
}
