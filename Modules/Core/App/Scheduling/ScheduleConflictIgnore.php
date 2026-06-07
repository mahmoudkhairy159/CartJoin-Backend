<?php

declare(strict_types=1);

namespace Modules\Core\App\Scheduling;

final class ScheduleConflictIgnore
{
    public function __construct(
        public readonly ?int $tripId = null,
        public readonly ?int $maintenanceRouteId = null,
        public readonly ?int $serviceRouteId = null,
    ) {}
}
