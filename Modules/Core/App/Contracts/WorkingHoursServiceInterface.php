<?php

declare(strict_types=1);

namespace Modules\Core\App\Contracts;

use Illuminate\Database\Eloquent\Model;

interface WorkingHoursServiceInterface
{
    /**
     * Create or update the working-hours + slots for a polymorphic workable
     * (Tenant / Vendor / Branch). Replaces existing slots for each supplied day.
     *
     * @param  Model  $entity  the workable owner (must expose workingHours())
     * @param  array<int, array{day: int|string, is_open: bool, slots?: array<int, array{from: string, to: string}>}>  $workingDays
     */
    public function createOrUpdate(Model $entity, array $workingDays): void;
}
