<?php

namespace Modules\Vehicle\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\Trip\App\Enums\TripRequestCarTypeEnum;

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

    /**
     * Filter by trip request car type (1–4): expands to matching {@see Vehicle} body_type values.
     * Query: ?request_car_type=1
     */
    public function requestCarType($value): self
    {
        if ($value === null || $value === '') {
            return $this;
        }

        $carType = TripRequestCarTypeEnum::tryFrom((int) $value);

        if ($carType === null) {
            return $this;
        }

        return $this->whereIn('body_type', $carType->matchingVehicleBodyTypeValues());
    }

    /**
     * Filter by one or more trip request car types; union of expanded vehicle body types.
     * Query: ?request_car_types[]=1&request_car_types[]=3 or comma-separated / JSON array string.
     */
    public function requestCarTypes($value): self
    {
        $ids = [];

        if (is_array($value)) {
            $ids = array_values(array_filter(array_map(intval(...), $value)));
        } elseif (is_string($value)) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $ids = array_values(array_filter(array_map(intval(...), $decoded)));
            } elseif (str_contains($value, ',')) {
                $ids = array_values(array_filter(array_map(intval(...), explode(',', $value))));
            } elseif ($value !== '') {
                $ids = [(int) $value];
            }
        } elseif ($value !== null && $value !== '') {
            $ids = [(int) $value];
        }

        if ($ids === []) {
            return $this;
        }

        $bodyValues = [];

        foreach ($ids as $id) {
            $carType = TripRequestCarTypeEnum::tryFrom($id);
            if ($carType !== null) {
                $bodyValues = array_merge($bodyValues, $carType->matchingVehicleBodyTypeValues());
            }
        }

        $bodyValues = array_values(array_unique($bodyValues));

        if ($bodyValues === []) {
            return $this;
        }

        return $this->whereIn('body_type', $bodyValues);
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

    /**
     * Filter vehicles that are available at the given date and time.
     *
     * Naive datetimes use the request timezone ({@see \App\Http\Middleware\SetTimezone} / X-Timezone),
     * consistent with {@see \App\Casts\RequestTimezone} storage and availability validation.
     *
     * Accepts:
     * - A datetime string: "2024-01-15 14:30:00" (naive → X-Timezone; ISO with Z/offset → that instant)
     * - An array with 'date' and optionally 'time' keys: ['date' => '2024-01-15', 'time' => '14:30:00']
     * - A date-only string: start of that calendar day in X-Timezone
     *
     * @param  string|array  $value
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function checkAvailable($value)
    {
        // Handle array input with separate date and time
        if (is_array($value)) {
            $date = $value['date'] ?? null;
            $time = $value['time'] ?? null;

            if ($date) {
                return $this->available($date, $time);
            }
        }

        // Handle string input - check if it contains a space (datetime format)
        if (is_string($value)) {
            // If it contains a space, treat as full datetime
            if (strpos($value, ' ') !== false) {
                return $this->available($value);
            }

            // Otherwise, treat as date only (time will be null, scope will use current time)
            return $this->available($value);
        }

        // If value is a DateTimeInterface, pass it directly
        if ($value instanceof \DateTimeInterface) {
            return $this->available($value);
        }

        // Fallback: try to parse as datetime
        return $this->available($value);
    }
}
