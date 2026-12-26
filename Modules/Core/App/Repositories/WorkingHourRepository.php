<?php

declare(strict_types=1);

namespace Modules\Core\App\Repositories;

use Illuminate\Database\Eloquent\Model;
use Modules\Core\App\Contracts\WorkingHourRepositoryInterface;
use Modules\Core\App\Models\WorkingHour;
use Modules\Core\App\Models\WorkingHourSlot;

final class WorkingHourRepository implements WorkingHourRepositoryInterface
{
    public function replace(Model $entity, array $workingDays): void
    {
        // Serialize competing replacements even when there are no day rows yet.
        $entity->newQuery()->whereKey($entity->getKey())->lockForUpdate()->firstOrFail([$entity->getKeyName()]);
        $days = [];
        foreach ($workingDays as $day) {
            $days[(int) $day['day']] = $day;
        }

        $entity->workingHours()->whereNotIn('day', array_keys($days))->delete();
        if ($days === []) {
            return;
        }

        $rows = [];
        foreach ($days as $number => $day) {
            $rows[] = [
                'workable_type' => $entity->getMorphClass(), 'workable_id' => $entity->getKey(),
                'day' => $number, 'is_open' => $day['is_open'],
            ];
        }
        WorkingHour::query()->upsert($rows, ['workable_type', 'workable_id', 'day'], ['is_open']);

        // Select the IDs through the morph relationship. The same numeric ID
        // may identify both a staff member and a store.
        $ids = $entity->workingHours()->toBase()->pluck('id', 'day');
        WorkingHourSlot::query()->whereIn('working_hour_id', $ids)->delete();
        $slots = [];
        $now = now();
        foreach ($days as $number => $day) {
            foreach ($day['slots'] ?? [] as $slot) {
                $slots[] = [
                    'working_hour_id' => $ids[$number], 'start_time' => $slot['from'], 'end_time' => $slot['to'],
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($slots, 150) as $batch) {
            WorkingHourSlot::query()->insert($batch);
        }
    }
}
