<?php

namespace Modules\Vehicle\App\Filters;

use EloquentFilter\ModelFilter;

class VehicleBrandFilter extends ModelFilter
{
    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->whereTranslationLike('title', "%$search%")
                ->orWhereTranslationLike('description', "%$search%")
                ->orWhereTranslationLike('slug', "%$search%");
        });
    }

    public function title($title)
    {
        return $this->where(function ($q) use ($title) {
            return $q->whereTranslationLike('title', "%$title%");
        });
    }

    public function description($description)
    {
        return $this->where(function ($q) use ($description) {
            return $q->whereTranslationLike('description', "%$description%");
        });
    }

    public function slug($slug)
    {
        return $this->where(function ($q) use ($slug) {
            return $q->whereTranslationLike('slug', "%$slug%");
        });
    }

    public function country($country)
    {
        return $this->where(function ($q) use ($country) {
            return $q->where('country_id', $country);
        });
    }
    public function status($status)
    {
        return $this->where('status', $status);
    }
}
