<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Filters;

use EloquentFilter\ModelFilter;

class LoyaltyAccountFilter extends ModelFilter
{
    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function userId($id)
    {
        return $this->where('user_id', $id);
    }

    public function loyaltyProgramId($id)
    {
        return $this->where('loyalty_program_id', $id);
    }

    public function tierId($id)
    {
        return $this->where('tier_id', $id);
    }

    public function pointsRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('points_balance', $range);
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
