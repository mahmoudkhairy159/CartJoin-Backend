<?php

declare(strict_types=1);

namespace App\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

class ActiveScope implements Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     */
    public function apply(Builder $builder, Model $model): void
    {

        if (Auth::guard('admin-api')->check() || Auth::guard('tenant-api')->check()) {
            return; // Don't apply the scope for admin requests
        }

        $builder->where($model->qualifyColumn('is_active'), 1);
    }
}
