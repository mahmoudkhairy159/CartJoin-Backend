<?php

namespace Modules\Maintenance\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\Maintenance\App\Enums\Emergency\EmergencyPriority;
use Modules\Maintenance\App\Enums\Emergency\EmergencyStatus;
use Modules\Maintenance\App\Enums\Emergency\EmergencyType;
use Modules\Maintenance\App\Enums\Emergency\SupportType;

class EmergencyFilter extends ModelFilter
{
    /**
     * Filter by search (across number, description, driver name, vehicle plate)
     *
     * @param  string|null  $search
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function search($search)
    {
        if (! $search) {
            return $this;
        }

        return $this->where(function ($q) use ($search) {
            $q->where('support_name', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhereHas('driver', function ($q2) use ($search) {
                    $q2->where('name', 'like', "%{$search}%");
                })
                ->orWhereHas('vehicle', function ($q2) use ($search) {
                    $q2->where('plate_number', 'like', "%{$search}%");
                });
        });
    }

    /**
     * Filter by driver ID.
     */
    public function driverId($driverId)
    {
        return $this->where('driver_id', $driverId);
    }

    /**
     * Filter by vehicle ID.
     */
    public function vehicleId($vehicleId)
    {
        return $this->where('vehicle_id', $vehicleId);
    }

    /**
     * Filter by trip ID.
     */
    public function tripId($tripId)
    {
        return $this->where('trip_id', $tripId);
    }

    /**
     * Filter by emergency type (enum or value).
     * Supports: 'vehicle', 'medical', 'other' or enum values (1, 2, 3)
     */
    public function type($type)
    {
        if ($type instanceof EmergencyType) {
            return $this->where('type', $type->value);
        }

        // Support string values: 'vehicle', 'medical', 'other'
        if (is_string($type)) {
            $typeLower = strtolower($type);
            if ($typeLower === 'vehicle') {
                return $this->where('type', EmergencyType::VEHICLE->value);
            } elseif ($typeLower === 'medical') {
                return $this->where('type', EmergencyType::MEDICAL->value);
            } elseif ($typeLower === 'other') {
                return $this->where('type', EmergencyType::OTHER->value);
            }
        }

        return $this->where('type', $type);
    }

    /**
     * Filter by emergency status (enum or value).
     */
    public function status($status)
    {
        if ($status instanceof EmergencyStatus) {
            return $this->where('status', $status->value);
        }

        if (is_array($status)) {
            return $this->whereIn('status', $status);
        }

        return $this->where('status', $status);
    }

    /**
     * Filter by priority (enum or value).
     */
    public function priority($priority)
    {
        if ($priority instanceof EmergencyPriority) {
            return $this->where('priority', $priority->value);
        }

        return $this->where('priority', $priority);
    }

    /**
     * Filter by support type (enum or value).
     */
    public function supportType($supportType)
    {
        if ($supportType instanceof SupportType) {
            return $this->where('support_type', $supportType->value);
        }

        return $this->where('support_type', $supportType);
    }

    /**
     * Filter by service center ID.
     */
    public function serviceCenterId($serviceCenterId)
    {
        return $this->where('service_center_id', $serviceCenterId);
    }

    /**
     * Filter by emergency code.
     */
    public function emergencyCode($code)
    {
        return $this->where('emergency_code', $code);
    }

    /**
     * Filter by date range or single date.
     * Supports:
     * - Single date: '2024-01-15'
     * - Date range: ['2024-01-01', '2024-01-31']
     */
    public function date($date)
    {
        if (is_array($date) && count($date) === 2) {
            return $this->whereBetween('reported_at', [$date['from'], $date['to']]);
        }

        return $this->whereDate('reported_at', $date);
    }

    /**
     * Filter by driver name, email, phone, or username.
     * Searches through the driver relationship.
     */
    public function driver($search)
    {
        return $this->whereHas('driver', function ($query) use ($search) {
            $query->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('username', 'like', "%{$search}%");
        });
    }

    /**
     * Filter by has attachment.
     */
    public function hasAttachment($value = true)
    {
        if ($value) {
            return $this->whereNotNull('attachment');
        }

        return $this->whereNull('attachment');
    }
}
