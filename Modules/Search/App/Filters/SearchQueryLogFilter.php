<?php

declare(strict_types=1);

namespace Modules\Search\App\Filters;

use EloquentFilter\ModelFilter;

class SearchQueryLogFilter extends ModelFilter
{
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
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
