<?php

namespace Modules\Driver\App\Filters;

use EloquentFilter\ModelFilter;

class DriverFilter extends ModelFilter
{
    public function search($search)
    {
        return $this->where(function ($q) use ($search) {
            return $q->whereLike('email', "%$search%")
                ->orWhereLike('username', "%$search%")
                ->orWhereLike('name', "%$search%");
        });
    }

    public function status($status)
    {
        return $this->where('status', $status);
    }

    public function rating($rating)
    {
        return $this->where('rating', $rating);
    }

    public function minRating($minRating)
    {
        return $this->where('rating', '>=', $minRating);
    }

    public function maxRating($maxRating)
    {
        return $this->where('rating', '<=', $maxRating);
    }

    public function licenseClass($class)
    {
        return $this->whereHas('license', function ($query) use ($class) {
            $query->whereJsonContains('license_class', (int) $class);
        });
    }

    public function plateType($plateType)
    {

        $types = is_array($plateType) ? $plateType : (array) json_decode($plateType, true);

        if (empty($types)) {
            return $this;
        }

        return $this->whereHas('license', function ($query) use ($types) {
            foreach ($types as $type) {
                $query->whereJsonContains('plate_type', $type);
            }
        });
    }

    public function createdRange($range)
    {

        if (empty($range) || ! is_array($range) || count($range) !== 2) {
            return $this;
        }
        $from = $range['from'];
        $to = $range['to'];
        if ($from && $to) {
            return $this->whereRaw('DATE(created_at) BETWEEN ? AND ?', [$from, $to]);
        } elseif ($from) {
            return $this->whereRaw('DATE(created_at) >= ?', [$from]);
        } elseif ($to) {
            return $this->whereRaw('DATE(created_at) <= ?', [$to]);
        }

        return $this;
    }

    public function deletedByUser($value = true)
    {
        return $this->where(function ($q) use ($value) {
            return $q->when($value, function ($q) {
                return $q->whereNotNull('deleted_by_user_at');
            })->when(! $value, function ($q) {
                return $q->whereNull('deleted_by_user_at');
            });
        });
    }

    /**
     * Filter drivers that are available at the given date and time.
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
        if (is_array($value)) {
            $date = $value['date'] ?? null;
            $time = $value['time'] ?? null;

            if ($date) {
                return $this->available($date, $time);
            }
        }

        if (is_string($value)) {
            if (strpos($value, ' ') !== false) {
                return $this->available($value);
            }

            return $this->available($value);
        }

        if ($value instanceof \DateTimeInterface) {
            return $this->available($value);
        }

        return $this->available($value);
    }
}
