<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use DomainException;
use Illuminate\Database\Eloquent\Model;

trait ImmutableTenantAssignment
{
    public static function bootImmutableTenantAssignment(): void
    {
        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_id')) {
                throw new DomainException('A financial record cannot change tenant ownership.');
            }
        });
    }
}
