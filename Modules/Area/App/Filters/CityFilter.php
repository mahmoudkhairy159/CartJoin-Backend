<?php

declare(strict_types=1);

namespace Modules\Area\App\Filters;

use EloquentFilter\ModelFilter;

class CityFilter extends ModelFilter
{
    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->whereTranslationLike('name', "%$search%");
        });
    }

    public function countryId($countryId)
    {
        return $this->where(function ($q) use ($countryId) {
            return $q->where('country_id', $countryId);
        });
    }

    public function stateId($stateId)
    {
        return $this->where(function ($q) use ($stateId) {
            return $q->where('state_id', $stateId);
        });
    }

    public function isActive($value)
    {
        return $this->where('is_active', (int) $value);
    }
}
