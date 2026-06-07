<?php

namespace Modules\Vehicle\App\Filters;

use EloquentFilter\ModelFilter;

class VehicleFilter extends ModelFilter
{
    public function brand($value)
    {
        return $this->where('vehicle_brand_id', $value);
    }

    public function model($value)
    {
        return $this->where('vehicle_model_id', $value);
    }

    public function models($value)
    {
        // Convert value to array if it's a string (comma-separated or single value)
        if (is_string($value)) {
            $value = strpos($value, ',') !== false
                ? explode(',', $value)
                : [$value];
        }

        // Ensure it's an array
        if (! is_array($value)) {
            $value = [$value];
        }

        return $this->whereHas('vehicleModel', function ($q) use ($value) {
            $q->whereIn('id', $value);
        });
    }

    public function country($value)
    {
        return $this->where('country_id', $value);
    }

    public function driverId($value)
    {
        return $this->where('driver_id', $value);
    }

    public function driverName($value)
    {
        return $this->whereHas('driver', function ($q) use ($value) {
            $q->whereLike('name', "%{$value}%")
                ->orWhereLike('phone', "%{$value}%");
        });
    }

    public function bodyType($value)
    {
        if (is_array($value)) {
            return $this->whereIn('body_type', $value);
        }

        return $this->where('body_type', $value);
    }





    public function gearBoxType($value)
    {
        if (is_array($value)) {
            return $this->whereIn('gearbox_type', $value);
        }

        return $this->where('gearbox_type', $value);
    }

    public function fuelType($value)
    {
        if (is_array($value)) {
            return $this->whereIn('fuel_type', $value);
        }

        return $this->where('fuel_type', $value);
    }

    public function type($value)
    {
        return $this->where('vehicle_model_type_id', $value);
    }

    public function year($value)
    {
        return $this->where('year', $value);
    }

    public function status($value)
    {
        return $this->where('status', $value)
            ->whereHas('vehicleBrand', function ($q) {
                $q->where('status', 1);
            })
            ->whereHas('vehicleModel', function ($q) {
                $q->where('status', 1);
            })
            ->whereHas('vehicleModelType', function ($q) {
                $q->where('status', 1);
            });
    }

    public function search($value)
    {
        return $this->where(function ($query) use ($value) {
            $query->whereHas('vehicleBrand', function ($q) use ($value) {
                $q->whereTranslationLike('title', "%{$value}%");
            })
                ->orWhereHas('vehicleModel', function ($q) use ($value) {
                    $q->whereTranslationLike('title', "%{$value}%");
                })
                ->orWhereHas('vehicleModelType', function ($q) use ($value) {
                    $q->whereTranslationLike('title', "%{$value}%");
                })
                ->orWhereHas('driver', function ($q) use ($value) {
                    $q->whereLike('name', "%{$value}%")
                        ->orWhereLike('phone', "%{$value}%")
                        ->orWhereLike('email', "%{$value}%")
                        ->orWhereLike('username', "%{$value}%");
                })
                ->orWhere('plate_number', 'like', "%{$value}%"); // Allow searching by exact ID
        });
    }

    public function yearFrom($value)
    {
        return $this->where('year', '>=', $value);
    }

    public function yearTo($value)
    {
        return $this->where('year', '<=', $value);
    }


}
