<?php

declare(strict_types=1);

namespace Modules\Area\App\Filters;

use EloquentFilter\ModelFilter;

class CountryFilter extends ModelFilter
{
    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->whereTranslationLike('name', "%$search%")->orWhere('code', 'LIKE', "%$search%");
        });
    }

    public function isActive($value)
    {
        return $this->where('is_active', (int) $value);
    }

    public function currencyId($id)
    {
        return $this->where('countries.currency_id', $id);
    }
}
