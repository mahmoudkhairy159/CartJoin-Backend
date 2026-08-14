<?php

declare(strict_types=1);

namespace App\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * BUG-003 — a self-deleted account (`deleted_by_user_at` set) must be
 * excluded from every ordinary read/write query — list, show, update,
 * toggle — for every guard, including Admin/Tenant. Restoration is the one
 * explicit, authorized workflow allowed to see and mutate the row, and it
 * must bypass this scope deliberately (see `UserRepository::restoreUserAccount()`).
 */
class NotSelfDeletedScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $builder->whereNull($model->qualifyColumn('deleted_by_user_at'));
    }
}
