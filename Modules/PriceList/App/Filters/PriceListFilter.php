<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class PriceListFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->where(fn ($query) => $query->whereHas('effectiveVersion', fn ($version) => $version->whereLike('name', "%$search%"))
                ->orWhere(fn ($legacy) => $legacy->whereDoesntHave('effectiveVersion')->whereLike('name', "%$search%")))
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function userGroupId($id)
    {
        return $this->whereEffective('user_group_id', $id);
    }

    public function currencyId($id)
    {
        return $this->whereEffective('currency_id', $id);
    }

    public function isActive($value)
    {
        return $this->whereEffective('is_active', (bool) $value);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }

    private function whereEffective(string $column, mixed $value): static
    {
        return $this->where(fn ($query) => $query->whereHas('effectiveVersion', fn ($version) => $version->where($column, $value))
            ->orWhere(fn ($legacy) => $legacy->whereDoesntHave('effectiveVersion')->where($column, $value)));
    }
}
