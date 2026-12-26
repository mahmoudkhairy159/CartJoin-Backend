<?php

declare(strict_types=1);

namespace Modules\Brand\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;
use Illuminate\Support\Facades\DB;

class BrandFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('website_url', "%$search%")
                ->orWhereTranslationLike('name', "%$search%")
                ->orWhereTranslationLike('slug', "%$search%")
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

    public function nameInitial(string $initial): static
    {
        $locale = app()->getLocale();
        $fallback = config('translatable.fallback_locale') ?: config('app.fallback_locale');
        $displayName = DB::table('brand_translations')
            ->select('name')
            ->whereColumn('brand_id', 'brands.id')
            ->whereIn('locale', [$locale, $fallback])
            ->whereNotNull('name')
            ->where('name', '<>', '')
            ->orderByRaw('case when locale = ? then 0 else 1 end', [$locale])
            ->limit(1);

        return $this->where($displayName, 'like', $initial.'%');
    }

    public function websiteUrl($url): static
    {
        return $this->where('website_url', 'LIKE', "%$url%");
    }

    public function isActive($value = true): static
    {
        return $this->where('is_active', $value);
    }

    public function active($value = true): static
    {
        return $this->where('is_active', $value);
    }

    public function status($status): static
    {
        return $this->where('is_active', $status);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
