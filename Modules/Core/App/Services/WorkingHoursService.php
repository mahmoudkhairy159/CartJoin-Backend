<?php

declare(strict_types=1);

namespace Modules\Core\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\App\Contracts\WorkingHourRepositoryInterface;
use Modules\Core\App\Contracts\WorkingHoursServiceInterface;

class WorkingHoursService implements WorkingHoursServiceInterface
{
    public function __construct(private readonly WorkingHourRepositoryInterface $hours) {}

    /**
     * @throws ValidationException
     */
    public function createOrUpdate(Model $entity, array $workingDays): void
    {
        $this->validateWorkingDays($workingDays);

        DB::transaction(fn () => $this->hours->replace($entity, $workingDays));
    }

    /**
     * @param  array<int, array{day: int|string, is_open: bool|int|string, slots?: array<int, array{from: string, to: string}>}>  $workingDays
     *
     * @throws ValidationException
     */
    private function validateWorkingDays(array $workingDays): void
    {
        $errors = [];

        foreach ($workingDays as $dayIndex => $day) {
            $slots = $day['slots'] ?? [];
            $isOpen = filter_var($day['is_open'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if ($isOpen === false && $slots !== []) {
                $errors["working_days.{$dayIndex}.slots"][] = __('validation.prohibited');

                continue;
            }

            if ($isOpen === true && $slots === []) {
                $errors["working_days.{$dayIndex}.slots"][] = __('validation.required');

                continue;
            }

            $normalizedSlots = [];

            foreach ($slots as $slotIndex => $slot) {
                $start = $this->minutesFromMidnight($slot['from'] ?? '');
                $end = $this->minutesFromMidnight($slot['to'] ?? '');

                if ($start === null || $end === null) {
                    continue;
                }

                if ($start >= $end) {
                    $errors["working_days.{$dayIndex}.slots.{$slotIndex}.to"][] = __('validation.after', [
                        'attribute' => "working_days.{$dayIndex}.slots.{$slotIndex}.to",
                        'date' => "working_days.{$dayIndex}.slots.{$slotIndex}.from",
                    ]);

                    continue;
                }

                $normalizedSlots[] = [
                    'index' => $slotIndex,
                    'start' => $start,
                    'end' => $end,
                ];
            }

            usort($normalizedSlots, static fn (array $left, array $right): int => $left['start'] <=> $right['start']);

            $previous = null;
            foreach ($normalizedSlots as $slot) {
                if ($previous !== null && $slot['start'] < $previous['end']) {
                    $errors["working_days.{$dayIndex}.slots.{$slot['index']}.from"][] = __('validation.distinct');
                }

                $previous = $slot;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function minutesFromMidnight(string $time): ?int
    {
        if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $matches)) {
            return null;
        }

        return ((int) $matches[1] * 60) + (int) $matches[2];
    }
}
