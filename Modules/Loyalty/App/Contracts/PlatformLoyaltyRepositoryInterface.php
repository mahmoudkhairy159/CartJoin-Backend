<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface PlatformLoyaltyRepositoryInterface
{
    /** @return array{object, LengthAwarePaginator} */
    public function liabilitySummary(?int $tenantId, int $perPage): array;

    /** @return list<int> */
    public function tenantIds(?int $tenantId): array;

    /** @return array<int, string|null> */
    public function tenantNames(array $ids): array;

    public function riskAlerts(?int $tenantId, ?int $status, int $perPage): LengthAwarePaginator;

    /** @return array<int, array{tenant_id:int, order_number:string}> */
    public function orderNumbers(array $ids): array;
}
