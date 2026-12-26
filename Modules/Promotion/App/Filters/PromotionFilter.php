<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class PromotionFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('name', "%$search%")
                ->orWhereLike('type', "%$search%")
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function status($status): static
    {
        return $this->where('status', $status);
    }

    public function type($type): static
    {
        return $this->where('type', $type);
    }

    public function priority($priority): static
    {
        return $this->where('priority', $priority);
    }

    public function isStackable($value): static
    {
        return $this->where('is_stackable', $value);
    }

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
