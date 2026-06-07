<?php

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

    public function tenantContractId($value)
    {
        return $this->whereHas('contracts', function ($query) use ($value) {
            $query->where('tenant_contracts.id', $value);
        });
    }

    public function search($value)
    {
        return $this->where(function ($q) use ($value) {
            return $q->whereTranslationLike('name', "%$value%")
                ->orWhereTranslationLike('slug', "%$value%")
                ->orWhereLike('address', "%$value%")
                ->orWhereLike('phone', "%$value%")
                ->orWhereLike('email', "%$value%")->orwhereHas('tenant', function ($query) use ($value) {
                    return $query->whereTranslationLike('name', "%$value%")
                        ->orWhereTranslationLike('slug', "%$value%")
                        ->orWhereLike('code', "%$value%")
                        ->orWhereLike('email', "%$value%")
                        ->orWhereLike('phone', "%$value%");
                });
        });
    }
}
