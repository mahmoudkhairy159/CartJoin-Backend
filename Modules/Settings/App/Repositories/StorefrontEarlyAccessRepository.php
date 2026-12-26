<?php

declare(strict_types=1);

namespace Modules\Settings\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Settings\App\Contracts\StorefrontEarlyAccessRepositoryInterface;
use Modules\Settings\App\Models\StorefrontEarlyAccess;
use Modules\Tenant\App\Models\Tenant;

final class StorefrontEarlyAccessRepository extends CustomBaseRepository implements StorefrontEarlyAccessRepositoryInterface
{
    public function model(): string
    {
        return StorefrontEarlyAccess::class;
    }

    public function findChoice(int $tenantId, string $key): ?StorefrontEarlyAccess
    {
        return $this->model->newQuery()->useWritePdo()
            ->where('tenant_id', $tenantId)->where('feature_key', $key)->first();
    }

    public function saveChoice(int $tenantId, string $key, bool $optedIn): StorefrontEarlyAccess
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->updateOrCreate(['tenant_id' => $tenantId, 'feature_key' => $key], ['opted_in' => $optedIn]);
    }

    public function lockTenant(int $tenantId): void
    {
        Tenant::query()->lockForUpdate()->findOrFail($tenantId);
    }
}
