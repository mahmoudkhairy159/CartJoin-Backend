<?php

declare(strict_types=1);

namespace Modules\Area\App\Filters;

use EloquentFilter\ModelFilter;

class StateFilter extends ModelFilter
{
    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->whereTranslationLike('name', "%$search%")->orWhere('code', 'LIKE', "%$search%");
        });
    }

    public function countryId($countryId)
    {
        return $this->where(function ($q) use ($countryId) {
            return $q->where('country_id', $countryId);
        });
    }

    public function isActive($value)
    {
        return $this->where('is_active', (int) $value);
    }
}
