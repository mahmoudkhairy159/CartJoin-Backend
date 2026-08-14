<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Excludes soft-removed vendor admins (deleted_by_user_at IS NOT NULL) from
 * every normal query. Removed rows are reachable only via an explicit
 * withRemoved()/onlyRemoved() call, matching the project's nullable-timestamp
 * soft-removal convention (no SoftDeletes trait).
 */
class NotRemovedScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $builder->whereNull($model->qualifyColumn('deleted_by_user_at'));
    }
}
