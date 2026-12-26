<?php

declare(strict_types=1);

namespace Modules\Search\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class SearchQueryLogFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('query', "%$search%")
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }

    public function zeroResultsOnly($value): static
    {
        if ($value) {
            return $this->where('result_count', 0);
        }

        return $this;
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
