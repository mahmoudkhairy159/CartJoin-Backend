<?php

namespace Modules\Maintenance\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\Maintenance\App\Enums\GasStation\FuelType;

class GasStationFilter extends ModelFilter
{
    public $relations = [];

    /**
     * Filter by is_petrol flag.
     *
     * @param  bool|int  $isPetrol
     * @return GasStationFilter
     */
    public function isPetrol($isPetrol)
    {
        return $this->where('is_petrol', filter_var($isPetrol, FILTER_VALIDATE_BOOLEAN));
    }

    /**
     * Filter by is_gas flag.
     *
     * @param  bool|int  $isGas
     * @return GasStationFilter
     */
    public function isGas($isGas)
    {
        return $this->where('is_gas', filter_var($isGas, FILTER_VALIDATE_BOOLEAN));
    }

    /**
     * Filter by fuel brand (enum or value).
     *
     * @param  mixed  $fuelBrand
     * @return GasStationFilter
     */
    public function fuelBrand($fuelBrand)
    {
        return $this->where('fuel_brand_id', $fuelBrand);
    }

    /**
     * Filter by fuel type (petrol, gas, or both).
     *
     * @param  string|int  $fuelType
     * @return GasStationFilter
     */
    public function fuelType($fuelType)
    {
        if ($fuelType == FuelType::PETROL->value) {
            return $this->where('is_petrol', 1)->where('is_gas', 0);
        } elseif ($fuelType == FuelType::GAS->value) {
            return $this->where('is_gas', 1)->where('is_petrol', 0);
        } elseif ($fuelType == FuelType::BOTH->value) {
            return $this->where('is_petrol', 1)->where('is_gas', 1);
        }

        return $this;
    }

    /**
     * Filter by status.
     *
     * @param  bool|int  $status
     * @return GasStationFilter
     */
    public function status($status)
    {
        return $this->where('status', $status);
    }

    /**
     * Filter by fuel_brand_id.
     *
     * @param  int  $fuelBrandId
     * @return GasStationFilter
     */
    public function fuelBrandId($fuelBrandId)
    {
        return $this->where('fuel_brand_id', $fuelBrandId);
    }

    /**
     * Filter by state and/or city.
     *
     * @param  array  $area  ['state_id' => int|null, 'city_id' => int|null]
     * @return GasStationFilter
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
     * @return GasStationFilter
     */
    public function address($address)
    {
        return $this->where('address', 'like', "%$address%");
    }

    /**
     * Filter by latitude range.
     *
     * @param  array|float  $lat
     * @return GasStationFilter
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
     * @param  array|float  $lng
     * @return GasStationFilter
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
     * @return GasStationFilter
     */
    public function search($title)
    {
        return $this->whereHas('translations', function ($q) use ($title) {
            $q->where('title', 'like', "%$title%");
        });
    }
}
