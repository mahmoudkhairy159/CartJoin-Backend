<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;

abstract class TenantScopedRepository extends CustomBaseRepository
{
    final public function queryForTenant(int $tenantId): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId);
    }

    /** A rejected write must abort the enclosing financial transaction. */
    final protected function persist(Model $record): void
    {
        if (($record->exists && $record->isDirty(['tenant_id', $record->getKeyName()])) || ! $record->save()) {
            throw new \RuntimeException('Gift card record could not be saved.');
        }
    }
}
