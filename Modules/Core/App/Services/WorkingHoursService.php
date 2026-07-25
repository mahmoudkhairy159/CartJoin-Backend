<?php

namespace Modules\Core\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Core\App\Contracts\WorkingHoursServiceInterface;

class WorkingHoursService implements WorkingHoursServiceInterface
{
    public function createOrUpdate(Model $entity, array $workingDays): void
    {
        DB::transaction(function () use ($entity, $workingDays) {
            foreach ($workingDays as $day) {
                $record = $entity->workingHours()->updateOrCreate(
                    ['day' => $day['day']],
                    ['is_open' => $day['is_open']]
                );

                $record->slots()->delete();

                if (! empty($day['slots'])) {
                    foreach ($day['slots'] as $slot) {
                        $record->slots()->create([
                            'start_time' => $slot['from'],
                            'end_time' => $slot['to'],
                        ]);
                    }
                }
            }
        });
    }
}
