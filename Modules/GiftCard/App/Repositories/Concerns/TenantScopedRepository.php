<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;

abstract class TenantScopedRepository extends CustomBaseRepository
{
    final public function queryForTenant(int $tenantId): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId);
    }
}
