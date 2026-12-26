<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class FlashSaleFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereTranslationLike('name', "%$search%")
                ->orWhereTranslationLike('slug', "%$search%")
                ->orWhereTranslationLike('description', "%$search%")
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function status($status)
    {
        return $this->where('status', $status);
    }

    public function tenantId($id)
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
