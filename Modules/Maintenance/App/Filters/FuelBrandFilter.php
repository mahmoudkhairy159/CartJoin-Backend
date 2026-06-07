<?php

namespace Modules\Maintenance\App\Filters;

use EloquentFilter\ModelFilter;

class FuelBrandFilter extends ModelFilter
{
    public $relations = [];

    /**
     * Filter by status.
     *
     * @param  bool|int  $status
     * @return FuelBrandFilter
     */
    public function status($status)
    {
        return $this->where('status', filter_var($status, FILTER_VALIDATE_BOOLEAN));
    }

    /**
     * Filter by translated title (localized search).
     *
     * @param  string  $title
     * @return FuelBrandFilter
     */
    public function title($title)
    {
        return $this->whereHas('translations', function ($q) use ($title) {
            $q->where('title', 'like', "%$title%");
        });
    }

    /**
     * Filter by translated description (localized search).
     *
     * @param  string  $description
     * @return FuelBrandFilter
     */
    public function description($description)
    {
        return $this->whereHas('translations', function ($q) use ($description) {
            $q->where('description', 'like', "%$description%");
        });
    }

    /**
     * General search filter (searches in title and description).
     *
     * @param  string  $search
     * @return FuelBrandFilter
     */
    public function search($search)
    {
        return $this->whereHas('translations', function ($q) use ($search) {
            $q->where('title', 'like', "%$search%")
                ->orWhere('description', 'like', "%$search%");
        });
    }
}
