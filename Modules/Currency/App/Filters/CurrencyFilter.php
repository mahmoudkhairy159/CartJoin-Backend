<?php

declare(strict_types=1);

namespace Modules\Currency\App\Filters;

use EloquentFilter\ModelFilter;

class CurrencyFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('code', "%$search%")
                ->orWhereLike('symbol', "%$search%")
                ->orWhereTranslationLike('name', "%$search%");
        });
    }

    public function code($code): static
    {
        return $this->whereLike('code', "%$code%");
    }

    public function isActive($value = true): static
    {
        return $this->where('is_active', $value ? 1 : 0);
    }

    public function createdBy($adminId): static
    {
        return $this->where('created_by', $adminId);
    }

    public function updatedBy($adminId): static
    {
        return $this->where('updated_by', $adminId);
    }

    public function exchangeRateRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('exchange_rate', $range);
        }

        return $this;
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
