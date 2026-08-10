<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Exceptions\Tenancy\TenantContextMissing;
use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

trait BelongsToCurrentTenant
{
    use BelongsToTenant;

    public static function bootBelongsToCurrentTenant(): void
    {
        static::creating(function (Model $model): void {
            if ($model->getAttribute('tenant_id') === null) {
                throw new TenantContextMissing($model::class);
            }
        });
    }
}
