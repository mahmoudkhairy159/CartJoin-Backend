<?php

declare(strict_types=1);

namespace Modules\User\App\Repositories;

use Modules\User\App\Contracts\TenantCustomerRepositoryInterface;
use Modules\User\App\Models\TenantCustomer;
use Prettus\Repository\Eloquent\BaseRepository;

final class TenantCustomerRepository extends BaseRepository implements TenantCustomerRepositoryInterface
{
    public function model(): string
    {
        return TenantCustomer::class;
    }

    public function ensureRelationship(int $tenantId, int $userId): TenantCustomer
    {
        // firstOrCreate recovers concurrent unique-key collisions. Existing
        // local restrictions and preferences must never be reset by a login.
        return $this->model->where('tenant_id', $tenantId)->firstOrCreate([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
        ]);
    }

    public function requireRelationship(?int $tenantId, int $userId): TenantCustomer
    {
        return TenantCustomer::query()->whereNotNull('tenant_id')->where('tenant_id', $tenantId)
            ->where('user_id', $userId)->firstOrFail();
    }
}
