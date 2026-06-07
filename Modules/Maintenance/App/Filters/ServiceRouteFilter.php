<?php

namespace Modules\Maintenance\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\Maintenance\App\Enums\ServiceRoute\ServiceRouteStatusEnum;
use Modules\Maintenance\App\Enums\ServiceRoute\ServiceRouteTypeEnum;

class ServiceRouteFilter extends ModelFilter
{
    public $relations = [];

    /**
     * Filter by type (ServiceRouteTypeEnum).
     *
     * @param  int|string  $type
     * @return ServiceRouteFilter
     */
    public function type($type)
    {
        if (is_numeric($type)) {
            return $this->where('type', (int) $type);
        }

        // Handle string names like 'FUEL', 'CARWASH', 'OFFICE'
        $typeUpper = strtoupper($type);
        foreach (ServiceRouteTypeEnum::cases() as $case) {
            if ($case->name === $typeUpper) {
                return $this->where('type', $case->value);
            }
        }

        return $this;
    }

    /**
     * Filter by status (ServiceRouteStatusEnum).
     *
     * @param  int|string  $status
     * @return ServiceRouteFilter
     */
    public function status($status)
    {
        if (is_numeric($status)) {
            return $this->where('status', (int) $status);
        }

        // Handle string names like 'IN_PROGRESS', 'COMPLETED', 'CANCELLED'
        $statusUpper = strtoupper($status);
        foreach (ServiceRouteStatusEnum::cases() as $case) {
            if ($case->name === $statusUpper) {
                return $this->where('status', $case->value);
            }
        }

        return $this;
    }

    /**
     * Filter by driver_id.
     *
     * @param  int  $driverId
     * @return ServiceRouteFilter
     */
    public function driverId($driverId)
    {
        return $this->where('driver_id', (int) $driverId);
    }

    /**
     * Filter by vehicle_id.
     *
     * @param  int  $vehicleId
     * @return ServiceRouteFilter
     */
    public function vehicleId($vehicleId)
    {
        return $this->where('vehicle_id', (int) $vehicleId);
    }

    /**
     * Filter by date range (created_at).
     *
     * @param  array|string  $date
     * @return ServiceRouteFilter
     */
    public function date($date)
    {
        if (is_array($date) && count($date) === 2) {
            return $this->whereBetween('created_at', [$date[0], $date[1]]);
        }

        return $this->whereDate('created_at', $date);
    }

    /**
     * Filter by date range using 'from' and 'to' parameters.
     *
     * @param  array  $range  ['from' => date, 'to' => date]
     * @return ServiceRouteFilter
     */
    public function dateRange($range)
    {
        if (is_array($range) && isset($range['from']) && isset($range['to'])) {
            return $this->whereBetween('created_at', [$range['from'], $range['to']]);
        }

        return $this;
    }

    /**
     * Filter by 'from' date (used with 'to' for date range).
     *
     * @param  string  $from
     * @return ServiceRouteFilter
     */
    public function from($from)
    {
        // If 'to' is also set, use whereBetween
        if (request()->has('to')) {
            return $this->whereBetween('created_at', [$from, request()->get('to')]);
        }

        return $this->where('created_at', '>=', $from);
    }

    /**
     * Filter by 'to' date (used with 'from' for date range).
     *
     * @param  string  $to
     * @return ServiceRouteFilter
     */
    public function to($to)
    {
        // If 'from' is also set, use whereBetween (handled in 'from' method)
        if (! request()->has('from')) {
            return $this->where('created_at', '<=', $to);
        }

        return $this;
    }

    /**
     * Filter by started_at date range.
     *
     * @param  array|string  $date
     * @return ServiceRouteFilter
     */
    public function startedAt($date)
    {
        if (is_array($date) && count($date) === 2) {
            return $this->whereBetween('started_at', [$date[0], $date[1]]);
        }

        return $this->whereDate('started_at', $date);
    }

    /**
     * Filter by ended_at date range.
     *
     * @param  array|string  $date
     * @return ServiceRouteFilter
     */
    public function endedAt($date)
    {
        if (is_array($date) && count($date) === 2) {
            return $this->whereBetween('ended_at', [$date[0], $date[1]]);
        }

        return $this->whereDate('ended_at', $date);
    }

    /**
     * Filter by destination type (polymorphic).
     *
     * @param  string  $destinationType
     * @return ServiceRouteFilter
     */
    public function destinationType($destinationType)
    {
        return $this->where('destination_type', $destinationType);
    }

    /**
     * Filter by destination_id.
     *
     * @param  int  $destinationId
     * @return ServiceRouteFilter
     */
    public function destinationId($destinationId)
    {
        return $this->where('destination_id', (int) $destinationId);
    }

    /**
     * Search in notes.
     *
     * @param  string  $search
     * @return ServiceRouteFilter
     */
    public function search($search)
    {
        return $this->where(function ($query) use ($search) {
            $query->where('notes', 'like', "%{$search}%")
                ->orWhereHas('driver', function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%");
                })
                ->orWhereHas('vehicle', function ($q) use ($search) {
                    $q->where('plate_number', 'like', "%{$search}%");
                });
        });
    }
}
