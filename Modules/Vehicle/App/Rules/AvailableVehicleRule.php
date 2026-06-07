<?php

declare(strict_types=1);

namespace Modules\Vehicle\App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\Core\App\Scheduling\ScheduleConflictIgnore;
use Modules\Core\App\Services\ResourceScheduleConflictService;

class AvailableVehicleRule implements ValidationRule
{
    public function __construct(
        protected mixed $rangeStart,
        protected mixed $rangeEnd = null,
        protected ?ScheduleConflictIgnore $ignore = null,
        protected bool $requireActiveVehicle = true,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (empty($value) || $this->rangeStart === null || $this->rangeStart === '') {
            return;
        }

        $service = app(ResourceScheduleConflictService::class);

        try {
            [$start, $end] = $service->resolveUtcRange($this->rangeStart, $this->rangeEnd);
        } catch (\Throwable) {
            $fail('Vehicle is not available at the selected date/time.');

            return;
        }

        $vehicleId = (int) $value;
        $ignore = $this->ignore ?? $this->resolveImplicitIgnoreFromRequest();

        if ($service->vehicleHasConflict($vehicleId, $start, $end, $ignore, $this->requireActiveVehicle)) {
            $fail('Vehicle is not available at the selected date/time.');
        }
    }

    private function resolveImplicitIgnoreFromRequest(): ScheduleConflictIgnore
    {
        $tripId = $this->resolveRouteOrInputId([
            '_current_trip_id',
            'trip_id',
            'tripId',
            'id',
        ], [
            'trip',
            'trip_id',
            'tripId',
            'id',
        ]);

        $maintenanceRouteId = $this->resolveRouteOrInputId([
            '_current_maintenance_route_id',
            'maintenance_route_id',
            'maintenanceRouteId',
        ], [
            'maintenance_route',
            'maintenanceRoute',
            'id',
        ]);

        return new ScheduleConflictIgnore(
            tripId: $tripId,
            maintenanceRouteId: $maintenanceRouteId
        );
    }

    /**
     * @param  array<int, string>  $inputKeys
     * @param  array<int, string>  $routeKeys
     */
    private function resolveRouteOrInputId(array $inputKeys, array $routeKeys): ?int
    {
        foreach ($routeKeys as $routeKey) {
            $routeValue = request()->route($routeKey);
            if (is_object($routeValue) && method_exists($routeValue, 'getKey')) {
                $id = (int) $routeValue->getKey();
                if ($id > 0) {
                    return $id;
                }
            }

            if (! is_object($routeValue) && $routeValue !== null && $routeValue !== '') {
                $id = (int) $routeValue;
                if ($id > 0) {
                    return $id;
                }
            }
        }

        foreach ($inputKeys as $inputKey) {
            $inputValue = request()->input($inputKey);
            if ($inputValue !== null && $inputValue !== '') {
                $id = (int) $inputValue;
                if ($id > 0) {
                    return $id;
                }
            }
        }

        return null;
    }
}
