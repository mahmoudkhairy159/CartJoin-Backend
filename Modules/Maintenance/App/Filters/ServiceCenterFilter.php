<?php

namespace Modules\Maintenance\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\Maintenance\App\Enums\ServiceCenter\ServiceType;

class ServiceCenterFilter extends ModelFilter
{
    public $relations = [];

    /**
     * Filter by is_periodic flag.
     *
     * @param  bool|int  $isPeriodic
     * @return ServiceCenterFilter
     */
    public function isPeriodic($isPeriodic)
    {
        return $this->where('is_periodic', filter_var($isPeriodic, FILTER_VALIDATE_BOOLEAN));
    }

    /**
     * Filter by is_critical flag.
     *
     * @param  bool|int  $isCritical
     * @return ServiceCenterFilter
     */
    public function isCritical($isCritical)
    {
        return $this->where('is_critical', filter_var($isCritical, FILTER_VALIDATE_BOOLEAN));
    }

    /**
     * Filter by service type (enum or value).
     *
     * @param  mixed  $serviceType
     * @return ServiceCenterFilter
     */
    public function serviceType($serviceType)
    {
        if ($serviceType == ServiceType::PERIODIC->value) {
            return $this->where('is_periodic', 1)->where('is_critical', 0);
        } elseif ($serviceType == ServiceType::CRITICAL->value) {
            return $this->where('is_critical', 1)->where('is_periodic', 0);
        } elseif ($serviceType == ServiceType::BOTH->value) {
            return $this->where('is_periodic', 1)->where('is_critical', 1);
        }

        return $this;
    }

    /**
     * Filter by criticality using an enum or string value.
     *
     * @param  mixed  $critical
     * @return ServiceCenterFilter
     */
    public function critical($critical)
    {
        // If passed 'critical' string, true, or equivalent enum value, set is_critical = 1
        if (is_string($critical) && strtolower($critical) === 'critical') {
            return $this->where('is_critical', 1);
        }
        if (is_object($critical) && method_exists($critical, 'value')) {
            // Expecting an enum object, check its value (1 means critical)
            return $this->where('is_critical', $critical->value == 1 ? 1 : 0);
        }
        if (filter_var($critical, FILTER_VALIDATE_BOOLEAN)) {
            return $this->where('is_critical', 1);
        }

        return $this->where('is_critical', 0);
    }

    /**
     * Filter by status.
     *
     * @param  bool|int  $status
     * @return ServiceCenterFilter
     */
    public function status($status)
    {
        return $this->where('status', $status);
    }

    /**
     * Filter by state and/or city.
     *
     * @param  array  $area  ['state_id' => int|null, 'city_id' => int|null]
     * @return ServiceCenterFilter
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
     * @return ServiceCenterFilter
     */
    public function address($address)
    {
        return $this->where('address', 'like', "%$address%");
    }

    /**
     * Filter by latitude range.
     *
     * @param  array  $lat
     * @return ServiceCenterFilter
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
     * @return ServiceCenterFilter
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
     * @return ServiceCenterFilter
     */
    public function search($title)
    {
        return $this->whereHas('translations', function ($q) use ($title) {
            $q->where('title', 'like', "%$title%");
        });
    }
}
