<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Filters;

use EloquentFilter\ModelFilter;

class LoyaltyAccountFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('public_id', "%$search%")
                ->orWhereHas('user', function ($q) use ($search) {
                    $q->whereLike('name', "%$search%")
                        ->orWhereLike('email', "%$search%")
                        ->orWhereLike('phone', "%$search%");
                })
                ->orWhereHas('loyaltyProgram', function ($q) use ($search) {
                    $q->whereLike('code', "%$search%")
                        ->orWhereTranslationLike('name', "%$search%");
                })
                ->orWhereHas('tier', function ($q) use ($search) {
                    $q->whereLike('code', "%$search%")
                        ->orWhereLike('name', "%$search%");
                })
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
