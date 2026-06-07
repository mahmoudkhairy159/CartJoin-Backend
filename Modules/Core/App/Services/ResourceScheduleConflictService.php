<?php

declare(strict_types=1);

namespace Modules\Core\App\Services;

use App\Support\RequestDateTimeNormalizer;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\App\Scheduling\ScheduleConflictIgnore;
use Modules\Driver\App\Enums\DriverStatus;
use Modules\Driver\App\Models\Driver;
use Modules\Maintenance\App\Enums\MaintenanceRoute\MaintenanceRouteStatusEnum;
use Modules\Maintenance\App\Enums\ServiceRoute\ServiceRouteStatusEnum;
use Modules\Maintenance\App\Models\MaintenanceRoute;
use Modules\Maintenance\App\Models\ServiceRoute;
use Modules\Trip\App\Enums\TripRequestStatusEnum;
use Modules\Trip\App\Enums\TripStatusEnum;
use Modules\Trip\App\Models\Trip;
use Modules\Trip\App\Models\TripRequest;
use Modules\Vehicle\App\Enums\VehicleStatusEnum;
use Modules\Vehicle\App\Models\Vehicle;

class ResourceScheduleConflictService
{
    /**
     * @return array{0: Carbon, 1: Carbon} UTC range (inclusive bounds for overlap checks)
     */
    public function resolveUtcRange(mixed $rangeStart, mixed $rangeEnd = null): array
    {
        $tz = RequestDateTimeNormalizer::requestTimezone();
        $start = RequestDateTimeNormalizer::normalizeToUtc($tz, $rangeStart);
        if ($start === null) {
            throw new \InvalidArgumentException('Invalid schedule range start.');
        }

        if ($rangeEnd === null || $rangeEnd === '') {
            $end = $start->copy();
        } else {
            $end = RequestDateTimeNormalizer::normalizeToUtc($tz, $rangeEnd);
        }

        if ($end === null) {
            throw new \InvalidArgumentException('Invalid schedule range end.');
        }

        if ($end->lessThan($start)) {
            throw new \InvalidArgumentException('Schedule range end is before start.');
        }

        return [$start->utc(), $end->utc()];
    }

    /**
     * Legacy filter signature: date + optional time, or single datetime.
     *
     * Naive date/time values use {@see RequestDateTimeNormalizer::requestTimezone()} (X-Timezone),
     * matching {@see RequestDateTimeNormalizer::combineDateTime()} and trip FormRequest prep.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function legacyInstantToUtcRange(string|DateTimeInterface $date, ?string $time = null): array
    {
        $tz = RequestDateTimeNormalizer::requestTimezone();

        if ($time === null || $time === '') {
            $start = RequestDateTimeNormalizer::normalizeToUtc($tz, $date);

            if ($start === null) {
                throw new \InvalidArgumentException('Invalid availability instant.');
            }

            return [$start->utc(), $start->utc()];
        }

        $dateStr = $date instanceof DateTimeInterface
            ? Carbon::instance($date)->timezone($tz)->toDateString()
            : Carbon::parse((string) $date, $tz)->toDateString();

        $combined = RequestDateTimeNormalizer::combineDateTime($tz, $dateStr, $time);

        return $this->resolveUtcRange($combined, null);
    }

    public function driverHasConflict(int $driverId, CarbonInterface $rangeStartUtc, CarbonInterface $rangeEndUtc, ?ScheduleConflictIgnore $ignore = null): bool
    {
        $ignore ??= new ScheduleConflictIgnore;

        $active = Driver::query()
            ->whereKey($driverId)
            ->where('status', DriverStatus::ACTIVE->value)
            ->exists();

        if (! $active) {
            return true;
        }

        if ($this->driverTripOverlaps($driverId, $rangeStartUtc, $rangeEndUtc, $ignore->tripId)) {
            return true;
        }

        if ($this->driverServiceRouteOverlaps($driverId, $rangeStartUtc, $rangeEndUtc, $ignore->serviceRouteId)) {
            return true;
        }

        if ($this->driverMaintenanceOverlaps($driverId, $rangeStartUtc, $rangeEndUtc, $ignore->maintenanceRouteId)) {
            return true;
        }

        return false;
    }

    public function vehicleHasConflict(int $vehicleId, CarbonInterface $rangeStartUtc, CarbonInterface $rangeEndUtc, ?ScheduleConflictIgnore $ignore = null, bool $requireActiveVehicle = true): bool
    {
        $ignore ??= new ScheduleConflictIgnore;

        if ($requireActiveVehicle) {
            $active = Vehicle::query()
                ->whereKey($vehicleId)
                ->where('status', VehicleStatusEnum::ACTIVE->value)
                ->exists();

            if (! $active) {
                return true;
            }
        }

        if ($this->vehicleTripOverlaps($vehicleId, $rangeStartUtc, $rangeEndUtc, $ignore->tripId)) {
            return true;
        }

        if ($this->vehicleServiceRouteOverlaps($vehicleId, $rangeStartUtc, $rangeEndUtc, $ignore->serviceRouteId)) {
            return true;
        }

        if ($this->vehicleMaintenanceOverlaps($vehicleId, $rangeStartUtc, $rangeEndUtc, $ignore->maintenanceRouteId)) {
            return true;
        }

        return false;
    }

    /**
     * Approved trip requests that already have a trip: block same driver/vehicle if linked trip overlaps the range.
     */
    public function approvedTripRequestTripChainConflicts(
        ?int $driverId,
        ?int $vehicleId,
        CarbonInterface $rangeStartUtc,
        CarbonInterface $rangeEndUtc,
        ?int $ignoreTripRequestId = null
    ): bool {
        if ($driverId === null && $vehicleId === null) {
            return false;
        }

        $start = $rangeStartUtc->copy()->utc()->format('Y-m-d H:i:s');
        $end = $rangeEndUtc->copy()->utc()->format('Y-m-d H:i:s');

        return TripRequest::query()
            ->where('status', TripRequestStatusEnum::APPROVED->value)
            ->whereNotNull('trip_id')
            ->when($ignoreTripRequestId !== null, fn (Builder $q) => $q->where('id', '!=', $ignoreTripRequestId))
            ->where(function (Builder $q) use ($driverId, $vehicleId) {
                if ($driverId !== null) {
                    $q->whereHas('drivers', fn (Builder $q2) => $q2->where('drivers.id', $driverId));
                }

                if ($vehicleId !== null) {
                    $method = $driverId !== null ? 'orWhere' : 'where';
                    $q->{$method}('vehicle_id', $vehicleId);
                }
            })
            ->whereHas('trip', function (Builder $q) use ($start, $end) {
                $q->whereIn('status', [
                    TripStatusEnum::SCHEDULED->value,
                    TripStatusEnum::IN_PROGRESS->value,
                ]);
                $this->applyTripIntervalOverlap($q, $start, $end);
            })
            ->exists();
    }

    public function driverHasInProgressTrip(int $driverId): bool
    {
        return Trip::query()
            ->whereHas('drivers', fn (Builder $q) => $q->where('drivers.id', $driverId))
            ->where('status', TripStatusEnum::IN_PROGRESS->value)
            ->exists();
    }

    public function driverHasInProgressMaintenanceRoute(int $driverId): bool
    {
        return MaintenanceRoute::query()
            ->where('driver_id', $driverId)
            ->where('status', MaintenanceRouteStatusEnum::IN_PROGRESS->value)
            ->exists();
    }

    public function driverHasInProgressServiceRoute(int $driverId, ?int $exceptServiceRouteId = null): bool
    {
        return ServiceRoute::query()
            ->where('driver_id', $driverId)
            ->where('status', ServiceRouteStatusEnum::IN_PROGRESS->value)
            ->when($exceptServiceRouteId !== null, fn (Builder $q) => $q->where('id', '!=', $exceptServiceRouteId))
            ->exists();
    }

    public function applyTripIntervalOverlap(Builder $tripsQuery, string $rangeStartUtc, string $rangeEndUtc): void
    {
        $tripsQuery->where(function (Builder $outer) use ($rangeStartUtc, $rangeEndUtc) {
            $outer->where(function (Builder $q2) use ($rangeStartUtc, $rangeEndUtc) {
                $q2->whereNotNull('scheduled_start_time')
                    ->whereNotNull('scheduled_end_time')
                    ->where('scheduled_start_time', '<=', $rangeEndUtc)
                    ->where('scheduled_end_time', '>=', $rangeStartUtc);
            })->orWhere(function (Builder $q2) use ($rangeStartUtc, $rangeEndUtc) {
                $q2->whereNotNull('actual_start_time')
                    ->whereNotNull('actual_end_time')
                    ->where('actual_start_time', '<=', $rangeEndUtc)
                    ->where('actual_end_time', '>=', $rangeStartUtc);
            })->orWhere(function (Builder $q2) use ($rangeEndUtc) {
                $q2->whereNotNull('scheduled_start_time')
                    ->whereNull('scheduled_end_time')
                    ->where('scheduled_start_time', '<=', $rangeEndUtc);
            })->orWhere(function (Builder $q2) use ($rangeEndUtc) {
                $q2->whereNotNull('actual_start_time')
                    ->whereNull('actual_end_time')
                    ->where('actual_start_time', '<=', $rangeEndUtc);
            });
        });
    }

    public function applyVehicleAvailableConstraints(Builder $vehicleQuery, CarbonInterface $rangeStartUtc, CarbonInterface $rangeEndUtc, ?ScheduleConflictIgnore $ignore = null): Builder
    {
        $ignore ??= new ScheduleConflictIgnore;
        $start = $rangeStartUtc->copy()->utc()->format('Y-m-d H:i:s');
        $end = $rangeEndUtc->copy()->utc()->format('Y-m-d H:i:s');

        return $vehicleQuery
            ->where('status', VehicleStatusEnum::ACTIVE->value)
            ->whereDoesntHave('trips', function (Builder $q) use ($start, $end, $ignore) {
                $q->whereIn('status', [
                    TripStatusEnum::SCHEDULED->value,
                    TripStatusEnum::IN_PROGRESS->value,
                ])
                    ->when($ignore->tripId !== null, fn (Builder $q2) => $q2->where('id', '!=', $ignore->tripId));
                $this->applyTripIntervalOverlap($q, $start, $end);
            })
            ->whereDoesntHave('serviceRoutes', function (Builder $q) use ($start, $end, $ignore) {
                $q->where('status', ServiceRouteStatusEnum::IN_PROGRESS->value)
                    ->when($ignore->serviceRouteId !== null, fn (Builder $q2) => $q2->where('id', '!=', $ignore->serviceRouteId));
                $this->applyServiceRouteIntervalOverlap($q, $start, $end);
            })
            ->whereDoesntHave('maintenanceRoutes', function (Builder $q) use ($start, $end, $ignore) {
                $q->when($ignore->maintenanceRouteId !== null, fn (Builder $q2) => $q2->where('id', '!=', $ignore->maintenanceRouteId));
                $this->applyMaintenanceRouteIntervalOverlap($q, $start, $end);
            });
    }

    public function applyDriverAvailableConstraints(Builder $driverQuery, CarbonInterface $rangeStartUtc, CarbonInterface $rangeEndUtc, ?ScheduleConflictIgnore $ignore = null): Builder
    {
        $ignore ??= new ScheduleConflictIgnore;
        $start = $rangeStartUtc->copy()->utc()->format('Y-m-d H:i:s');
        $end = $rangeEndUtc->copy()->utc()->format('Y-m-d H:i:s');

        return $driverQuery
            ->where('status', DriverStatus::ACTIVE->value)
            ->whereDoesntHave('trips', function (Builder $q) use ($start, $end, $ignore) {
                $q->whereIn('status', [
                    TripStatusEnum::SCHEDULED->value,
                    TripStatusEnum::IN_PROGRESS->value,
                ])
                    ->when($ignore->tripId !== null, fn (Builder $q2) => $q2->where('id', '!=', $ignore->tripId));
                $this->applyTripIntervalOverlap($q, $start, $end);
            })
            ->whereDoesntHave('serviceRoutes', function (Builder $q) use ($start, $end, $ignore) {
                $q->where('status', ServiceRouteStatusEnum::IN_PROGRESS->value)
                    ->when($ignore->serviceRouteId !== null, fn (Builder $q2) => $q2->where('id', '!=', $ignore->serviceRouteId));
                $this->applyServiceRouteIntervalOverlap($q, $start, $end);
            })
            ->whereDoesntHave('maintenanceRoutes', function (Builder $q) use ($start, $end, $ignore) {
                $q->when($ignore->maintenanceRouteId !== null, fn (Builder $q2) => $q2->where('id', '!=', $ignore->maintenanceRouteId));
                $this->applyMaintenanceRouteIntervalOverlap($q, $start, $end);
            });
    }

    private function driverTripOverlaps(int $driverId, CarbonInterface $rangeStartUtc, CarbonInterface $rangeEndUtc, ?int $ignoreTripId): bool
    {
        $start = $rangeStartUtc->copy()->utc()->format('Y-m-d H:i:s');
        $end = $rangeEndUtc->copy()->utc()->format('Y-m-d H:i:s');

        return Trip::query()
            ->whereHas('drivers', fn (Builder $q) => $q->where('drivers.id', $driverId))
            ->whereIn('status', [
                TripStatusEnum::SCHEDULED->value,
                TripStatusEnum::IN_PROGRESS->value,
            ])
            ->when($ignoreTripId !== null, fn (Builder $q) => $q->where('id', '!=', $ignoreTripId))
            ->where(function (Builder $q) use ($start, $end) {
                $this->applyTripIntervalOverlap($q, $start, $end);
            })
            ->exists();
    }

    private function vehicleTripOverlaps(int $vehicleId, CarbonInterface $rangeStartUtc, CarbonInterface $rangeEndUtc, ?int $ignoreTripId): bool
    {
        $start = $rangeStartUtc->copy()->utc()->format('Y-m-d H:i:s');
        $end = $rangeEndUtc->copy()->utc()->format('Y-m-d H:i:s');

        return Trip::query()
            ->where('vehicle_id', $vehicleId)
            ->whereIn('status', [
                TripStatusEnum::SCHEDULED->value,
                TripStatusEnum::IN_PROGRESS->value,
            ])
            ->when($ignoreTripId !== null, fn (Builder $q) => $q->where('id', '!=', $ignoreTripId))
            ->where(function (Builder $q) use ($start, $end) {
                $this->applyTripIntervalOverlap($q, $start, $end);
            })
            ->exists();
    }

    private function driverServiceRouteOverlaps(int $driverId, CarbonInterface $rangeStartUtc, CarbonInterface $rangeEndUtc, ?int $ignoreServiceRouteId): bool
    {
        $start = $rangeStartUtc->copy()->utc()->format('Y-m-d H:i:s');
        $end = $rangeEndUtc->copy()->utc()->format('Y-m-d H:i:s');

        return ServiceRoute::query()
            ->where('driver_id', $driverId)
            ->where('status', ServiceRouteStatusEnum::IN_PROGRESS->value)
            ->when($ignoreServiceRouteId !== null, fn (Builder $q) => $q->where('id', '!=', $ignoreServiceRouteId))
            ->where(function (Builder $q) use ($start, $end) {
                $this->applyServiceRouteIntervalOverlap($q, $start, $end);
            })
            ->exists();
    }

    private function vehicleServiceRouteOverlaps(int $vehicleId, CarbonInterface $rangeStartUtc, CarbonInterface $rangeEndUtc, ?int $ignoreServiceRouteId): bool
    {
        $start = $rangeStartUtc->copy()->utc()->format('Y-m-d H:i:s');
        $end = $rangeEndUtc->copy()->utc()->format('Y-m-d H:i:s');

        return ServiceRoute::query()
            ->where('vehicle_id', $vehicleId)
            ->where('status', ServiceRouteStatusEnum::IN_PROGRESS->value)
            ->when($ignoreServiceRouteId !== null, fn (Builder $q) => $q->where('id', '!=', $ignoreServiceRouteId))
            ->where(function (Builder $q) use ($start, $end) {
                $this->applyServiceRouteIntervalOverlap($q, $start, $end);
            })
            ->exists();
    }

    private function driverMaintenanceOverlaps(int $driverId, CarbonInterface $rangeStartUtc, CarbonInterface $rangeEndUtc, ?int $ignoreMaintenanceRouteId): bool
    {
        return $this->maintenanceOverlapsQuery($driverId, 'driver_id', $rangeStartUtc, $rangeEndUtc, $ignoreMaintenanceRouteId)->exists();
    }

    private function vehicleMaintenanceOverlaps(int $vehicleId, CarbonInterface $rangeStartUtc, CarbonInterface $rangeEndUtc, ?int $ignoreMaintenanceRouteId): bool
    {
        return $this->maintenanceOverlapsQuery($vehicleId, 'vehicle_id', $rangeStartUtc, $rangeEndUtc, $ignoreMaintenanceRouteId)->exists();
    }

    private function maintenanceOverlapsQuery(int $id, string $column, CarbonInterface $rangeStartUtc, CarbonInterface $rangeEndUtc, ?int $ignoreMaintenanceRouteId): Builder
    {
        $start = $rangeStartUtc->copy()->utc()->format('Y-m-d H:i:s');
        $end = $rangeEndUtc->copy()->utc()->format('Y-m-d H:i:s');

        return MaintenanceRoute::query()
            ->where($column, $id)
            ->when($ignoreMaintenanceRouteId !== null, fn (Builder $q) => $q->where('id', '!=', $ignoreMaintenanceRouteId))
            ->where(function (Builder $outer) use ($start, $end) {
                $outer->where(function (Builder $q) use ($start, $end) {
                    $q->whereIn('status', [
                        MaintenanceRouteStatusEnum::APPROVED->value,
                        MaintenanceRouteStatusEnum::IN_PROGRESS->value,
                    ])
                        ->whereNotNull('started_at')
                        ->where(function (Builder $timeQuery) use ($start, $end) {
                            $timeQuery->where(function (Builder $sub) use ($start, $end) {
                                $sub->whereNotNull('ended_at')
                                    ->where('started_at', '<=', $end)
                                    ->where('ended_at', '>=', $start);
                            })->orWhere(function (Builder $sub) use ($end) {
                                $sub->whereNull('ended_at')
                                    ->where('started_at', '<=', $end);
                            });
                        });
                })->orWhere(function (Builder $q) use ($start, $end) {
                    $q->whereIn('status', [
                        MaintenanceRouteStatusEnum::PENDING->value,
                        MaintenanceRouteStatusEnum::APPROVED->value,
                    ])
                        ->whereNull('started_at')
                        ->whereNotNull('scheduled_maintenance_time')
                        ->where('scheduled_maintenance_time', '>=', $start)
                        ->where('scheduled_maintenance_time', '<=', $end);
                });
            });
    }

    private function applyServiceRouteIntervalOverlap(Builder $q, string $rangeStartUtc, string $rangeEndUtc): void
    {
        $q->where(function (Builder $outer) use ($rangeStartUtc, $rangeEndUtc) {
            $outer->where(function (Builder $sub) use ($rangeStartUtc, $rangeEndUtc) {
                $sub->whereNotNull('started_at')
                    ->whereNotNull('ended_at')
                    ->where('started_at', '<=', $rangeEndUtc)
                    ->where('ended_at', '>=', $rangeStartUtc);
            })->orWhere(function (Builder $sub) use ($rangeEndUtc) {
                $sub->whereNotNull('started_at')
                    ->whereNull('ended_at')
                    ->where('started_at', '<=', $rangeEndUtc);
            });
        });
    }

    private function applyMaintenanceRouteIntervalOverlap(Builder $q, string $rangeStartUtc, string $rangeEndUtc): void
    {
        $q->where(function (Builder $outer) use ($rangeStartUtc, $rangeEndUtc) {
            $outer->where(function (Builder $sub) use ($rangeStartUtc, $rangeEndUtc) {
                $sub->whereIn('status', [
                    MaintenanceRouteStatusEnum::APPROVED->value,
                    MaintenanceRouteStatusEnum::IN_PROGRESS->value,
                ])
                    ->whereNotNull('started_at')
                    ->where(function (Builder $timeQuery) use ($rangeStartUtc, $rangeEndUtc) {
                        $timeQuery->where(function (Builder $inner) use ($rangeStartUtc, $rangeEndUtc) {
                            $inner->whereNotNull('ended_at')
                                ->where('started_at', '<=', $rangeEndUtc)
                                ->where('ended_at', '>=', $rangeStartUtc);
                        })->orWhere(function (Builder $inner) use ($rangeEndUtc) {
                            $inner->whereNull('ended_at')
                                ->where('started_at', '<=', $rangeEndUtc);
                        });
                    });
            })->orWhere(function (Builder $sub) use ($rangeStartUtc, $rangeEndUtc) {
                $sub->whereIn('status', [
                    MaintenanceRouteStatusEnum::PENDING->value,
                    MaintenanceRouteStatusEnum::APPROVED->value,
                ])
                    ->whereNull('started_at')
                    ->whereNotNull('scheduled_maintenance_time')
                    ->where('scheduled_maintenance_time', '>=', $rangeStartUtc)
                    ->where('scheduled_maintenance_time', '<=', $rangeEndUtc);
            });
        });
    }
}
