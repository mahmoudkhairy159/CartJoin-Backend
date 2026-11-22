<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Filters;

use EloquentFilter\ModelFilter;

class TenantBranchFilter extends ModelFilter
{
    /**
     * Related Models that have ModelFilters as well as the method on the ModelFilter
     * As [relationMethod => [input_key1, input_key2]].
     *
     * @var array
     */
    public $relations = [];

    public function tenantId($value)
    {
        return $this->where('tenant_id', $value);
    }

    public function status(int $value)
    {
        return $this->where('tenant_branches.status', $value);
    }

    public function search($value)
    {
        return $this->where(function ($q) use ($value) {
            return $q->whereTranslationLike('name', "%$value%")
                ->orWhereTranslationLike('slug', "%$value%")
                ->orWhereLike('phone', "%$value%")
                ->orWhereLike('email', "%$value%")
                ->orWhereHas('address', function ($query) use ($value) {
                    // `address` lives in branch_address_translations.
                    $query->whereTranslationLike('address', "%$value%")
                        ->orWhereLike('postal_code', "%$value%")
                        ->orWhereLike('phone', "%$value%");
                })
                ->orwhereHas('tenant', function ($query) use ($value) {
                    return $query->whereTranslationLike('name', "%$value%")
                        ->orWhereTranslationLike('slug', "%$value%")
                        ->orWhereLike('code', "%$value%")
                        ->orWhereLike('email', "%$value%")
                        ->orWhereLike('phone', "%$value%");
                });
        });
    }
}
