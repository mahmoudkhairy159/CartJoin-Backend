<?php

namespace Modules\Maintenance\App\Filters;

use EloquentFilter\ModelFilter;

class CarWashFilter extends ModelFilter
{
    public $relations = [];

    /**
     * Filter by status.
     *
     * @param  bool|int  $status
     * @return CarWashFilter
     */
    public function status($status)
    {
        return $this->where('status', $status);
    }

    /**
     * Filter by state and/or city.
     *
     * @param  array  $area  ['state_id' => int|null, 'city_id' => int|null]
     * @return CarWashFilter
     */
    public function area($area)
    {
        if (is_array($area)) {
            if (isset($area['state_id']) && $area['state_id']) {
                $this->where('state_id', $area['state_id']);
            }
            if (isset($area['city_id']) && $area['city_id']) {
                $this->where('city_id', $area['city_id']);
            }
        }

        return $this;
    }

    /**
     * Filter by address.
     *
     * @param  string  $address
     * @return CarWashFilter
     */
    public function address($address)
    {
        return $this->where('address', 'like', "%$address%");
    }

    /**
     * Filter by latitude range.
     *
     * @param  array  $lat
     * @return CarWashFilter
     */
    public function latitude($lat)
    {
        if (is_array($lat) && count($lat) === 2) {
            return $this->whereBetween('latitude', [$lat[0], $lat[1]]);
        }

        return $this->where('latitude', $lat);
    }

    /**
     * Filter by longitude range.
     *
     * @param  array  $lng
     * @return CarWashFilter
     */
    public function longitude($lng)
    {
        if (is_array($lng) && count($lng) === 2) {
            return $this->whereBetween('longitude', [$lng[0], $lng[1]]);
        }

        return $this->where('longitude', $lng);
    }

    /**
     * Filter by translated title (localized search).
     *
     * @param  string  $title
     * @return CarWashFilter
     */
    public function search($title)
    {
        return $this->whereHas('translations', function ($q) use ($title) {
            $q->where('title', 'like', "%$title%");
        });
    }
}

