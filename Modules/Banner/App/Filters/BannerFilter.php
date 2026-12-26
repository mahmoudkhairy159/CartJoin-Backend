<?php

declare(strict_types=1);

namespace Modules\Banner\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;
use Modules\Banner\App\Enums\BannerPlacement;

class BannerFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('link_url', "%$search%")
                ->orWhereTranslationLike('title', "%$search%")
                ->orWhereTranslationLike('slug', "%$search%")
                ->orWhereTranslationLike('subtitle', "%$search%")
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

    /**
     * Accepts either the int enum value or the machine key (e.g. "popup").
     */
    public function placement($placement)
    {
        // Already numeric (int enum value) — filter directly.
        if (is_numeric($placement)) {
            return $this->where('placement', (int) $placement);
        }

        // Otherwise resolve the machine key to the enum value.
        $case = BannerPlacement::fromKey((string) $placement);

        // An unknown key must match nothing. A literal false predicate avoids
        // comparing an unsigned column against a negative sentinel value.
        return $case
            ? $this->where('placement', $case->value)
            : $this->whereRaw('1 = 0');
    }

    public function isActive($value)
    {
        return $this->where('is_active', (bool) $value);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
