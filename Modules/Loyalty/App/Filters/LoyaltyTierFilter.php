<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Filters;

use EloquentFilter\ModelFilter;

class LoyaltyTierFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('name', "%$search%")
                ->orWhereLike('code', "%$search%")
                ->orWhereLike('public_id', "%$search%")
                ->orWhereHas('translations', function ($q) use ($search) {
                    $q->where('name', 'like', "%$search%");
                })
                ->orWhereHas('loyaltyProgram', function ($q) use ($search) {
                    $q->whereLike('code', "%$search%")
                        ->orWhereTranslationLike('name', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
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

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }
}
