<?php

namespace Modules\Maintenance\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\Maintenance\App\Enums\MaintenanceRoute\MaintenanceRouteStatusEnum;
use Modules\Maintenance\App\Enums\ServiceCenter\ServiceType;

class MaintenanceRouteFilter extends ModelFilter
{
    public $relations = [];

    public function status($status)
    {
        if (is_array($status)) {
            $numericStatuses = array_filter($status, 'is_numeric');
            $stringStatuses = array_diff($status, $numericStatuses);

            $values = [];

            foreach ($numericStatuses as $numStatus) {
                $values[] = (int) $numStatus;
            }

            foreach ($stringStatuses as $stringStatus) {
                $statusUpper = strtoupper($stringStatus);
                foreach (MaintenanceRouteStatusEnum::cases() as $case) {
                    if ($case->name === $statusUpper) {
                        $values[] = $case->value;
                        break;
                    }
                }
            }

            if (! empty($values)) {
                return $this->whereIn('status', $values);
            }

            return $this;
        }

        if (is_numeric($status)) {
            return $this->where('status', (int) $status);
        }

        $statusUpper = strtoupper($status);
        foreach (MaintenanceRouteStatusEnum::cases() as $case) {
            if ($case->name === $statusUpper) {
                return $this->where('status', $case->value);
            }
        }

        return $this;
    }

    public function type($type)
    {
        if (is_numeric($type)) {
            return $this->where('type', (int) $type);
        }

        $typeUpper = strtoupper($type);
        foreach (ServiceType::cases() as $case) {
            if ($case->name === $typeUpper) {
                return $this->where('type', $case->value);
            }
        }

        return $this;
    }

    public function driverId($driverId)
    {
        return $this->where('driver_id', (int) $driverId);
    }

    public function vehicleId($vehicleId)
    {
        return $this->where('vehicle_id', (int) $vehicleId);
    }

    public function serviceCenterId($serviceCenterId)
    {
        if (is_array($serviceCenterId)) {
            return $this->whereIn('service_center_id', $serviceCenterId);
        }

        return $this->where('service_center_id', (int) $serviceCenterId);
    }

    public function date($date)
    {
        if (is_array($date) && count($date) === 2) {
            return $this->whereBetween('created_at', [$date[0], $date[1]]);
        }

        return $this->whereDate('created_at', $date);
    }

    public function startedAt($date)
    {
        if (is_array($date) && count($date) === 2) {
            return $this->whereBetween('started_at', [$date[0], $date[1]]);
        }

        return $this->whereDate('started_at', $date);
    }

    public function endedAt($date)
    {
        if (is_array($date) && count($date) === 2) {
            return $this->whereBetween('ended_at', [$date[0], $date[1]]);
        }

        return $this->whereDate('ended_at', $date);
    }

    /**
     * Filter by scheduled maintenance time (single date or date range).
     *
     * @param  string|array  $date  Date string (Y-m-d) or [from, to] range
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scheduledMaintenanceTime($date)
    {

        return $this->whereDate('scheduled_maintenance_time', $date);
    }

    public function search($search)
    {
        return $this->where(function ($query) use ($search) {
            $query->where('notes', 'like', "%{$search}%");
            $query->orWhereHas('driver', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%");
            });
            $query->orWhereHas('vehicle', function ($q) use ($search) {
                $q->where('plate_number', 'like', "%{$search}%");
            });
            $query->orWhereHas('serviceCenter', function ($q) use ($search) {
                $q->whereTranslationLike('title', "%{$search}%");
            });
        });
    }
}
