<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Filters;

use EloquentFilter\ModelFilter;

class LoyaltyTierFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereLike('name', "%$search%");
    }

    public function loyaltyProgramId($id)
    {
        return $this->where('loyalty_program_id', $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
