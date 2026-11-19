<?php

declare(strict_types=1);

namespace Modules\Reports\App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final readonly class CohortPeriod
{
    public function __construct(public string $from, public string $to, public string $asOf) {}

    public static function fromInput(array $input): self
    {
        $now = CarbonImmutable::now('UTC');
        try {
            $from = (string) ($input['from'] ?? $now->startOfMonth()->subMonthsNoOverflow(11)->toDateString());
            $to = (string) ($input['to'] ?? $now->endOfMonth()->toDateString());
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $from, 'UTC');
            $end = CarbonImmutable::createFromFormat('!Y-m-d', $to, 'UTC');
            if (($input['period'] ?? 'monthly') !== 'monthly' || $start->format('Y-m-d') !== $from || $end->format('Y-m-d') !== $to
                || $start->day !== 1 || $end->toDateString() !== $end->endOfMonth()->toDateString() || $end->lt($start)
                || $end->gt($now->endOfMonth()) || $start->diffInMonths($end->startOfMonth()) > 11) {
                throw new \InvalidArgumentException;
            }
        } catch (\Throwable) {
            throw ValidationException::withMessages(['period' => __('reports::app.cohort_period')]);
        }

        return new self($from, $to, $now->startOfDay()->toDateTimeString());
    }
}
