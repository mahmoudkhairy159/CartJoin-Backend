<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Services;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Modules\SettlementPayout\App\DTOs\SettlementPeriod;
use Modules\SettlementPayout\App\Enums\SettlementCadence;
use Modules\SettlementPayout\App\Models\TenantVendorSettlementSetting;

/**
 * Resolves half-open UTC settlement windows `[period_start, period_end)` from
 * a relationship schedule (data-model.md §1 / REQ-058-002).
 *
 * Boundaries are computed in the configured timezone (DST-safe) and then
 * persisted as UTC. A period is exclusive on its end: a row effective at
 * exactly `period_end` belongs to the next period.
 */
class SettlementPeriodResolver
{
    // A fixed ISO Monday keeps every other week stable across settings edits and year boundaries.
    private const BIWEEKLY_ANCHOR = '1970-01-05';

    /**
     * Resolve the period that most recently closed (i.e. the one currently
     * due for generation), or null for manual cadence / no closing day.
     */
    public function duePeriod(TenantVendorSettlementSetting $setting, ?CarbonImmutable $at = null): ?SettlementPeriod
    {
        if ($setting->cadence === SettlementCadence::MANUAL || $setting->closing_day === null) {
            return null;
        }

        $end = $this->boundaryAtOrBefore($setting, $at ?? CarbonImmutable::now('UTC'));
        $start = $this->boundaryAtOrBefore($setting, $end->setTimezone('UTC')->subSecond());

        return $this->window($setting->timezone, $start->toIso8601String(), $end->toIso8601String());
    }

    public function boundaryAtOrBefore(TenantVendorSettlementSetting $setting, CarbonImmutable $at): CarbonImmutable
    {
        $local = $at->setTimezone($setting->timezone);
        $closingDay = (int) $setting->closing_day;
        if ($setting->cadence === SettlementCadence::MONTHLY) {
            $boundary = $local->startOfMonth()->setDay($closingDay)->startOfDay();

            return $boundary->gt($local) ? $boundary->subMonthNoOverflow()->startOfDay() : $boundary;
        }

        $daysSinceClose = ((int) $local->format('N') - $closingDay + 7) % 7;
        $boundary = $local->subDays($daysSinceClose)->startOfDay();
        if ($setting->cadence === SettlementCadence::BIWEEKLY) {
            $anchor = CarbonImmutable::parse(self::BIWEEKLY_ANCHOR, 'UTC')->addDays($closingDay - 1);
            $date = CarbonImmutable::parse($boundary->toDateString(), 'UTC');
            if ((int) $anchor->diffInWeeks($date) % 2 !== 0) {
                $boundary = $boundary->subWeek()->startOfDay();
            }
        }

        return $boundary;
    }

    public function nextBoundary(TenantVendorSettlementSetting $setting, CarbonImmutable $after): CarbonImmutable
    {
        $boundary = $this->boundaryAtOrBefore($setting, $after);

        return (match ($setting->cadence) {
            SettlementCadence::WEEKLY => $boundary->addWeek(),
            SettlementCadence::BIWEEKLY => $boundary->addWeeks(2),
            SettlementCadence::MONTHLY => $boundary->addMonthNoOverflow(),
            SettlementCadence::MANUAL => throw new \LogicException('Manual schedules have no next boundary.'),
        })->startOfDay()->utc();
    }

    /**
     * Resolve an explicit window (manual / ad-hoc generation). The boundaries
     * are interpreted as UTC and produced half-open.
     */
    public function window(string $timezone, string $from, string $to): SettlementPeriod
    {
        $start = CarbonImmutable::parse($from, 'UTC')->utc();
        $end = CarbonImmutable::parse($to, 'UTC')->utc();

        return new SettlementPeriod(
            start: $start->microsecond === 0 ? $start->toIso8601String() : $start->format('Y-m-d\TH:i:s.uP'),
            end: $end->microsecond === 0 ? $end->toIso8601String() : $end->format('Y-m-d\TH:i:s.uP'),
            timezone: $timezone,
        );
    }

    /**
     * Validate that a timezone is a real IANA identifier.
     *
     * @throws \InvalidArgumentException
     */
    public function assertValidTimezone(string $timezone): void
    {
        try {
            new DateTimeZone($timezone);
        } catch (\Throwable) {
            throw new \InvalidArgumentException(
                __('settlementpayout::app.errors.invalid-timezone', ['timezone' => $timezone])
            );
        }
    }

    /**
     * Validate the closing day semantics for the given cadence.
     *
     * @throws \InvalidArgumentException
     */
    public function assertValidClosingDay(SettlementCadence $cadence, ?int $closingDay): void
    {
        if ($cadence === SettlementCadence::MANUAL) {
            return; // no closing day required
        }

        if ($closingDay === null) {
            throw new \InvalidArgumentException(
                __('settlementpayout::app.errors.closing-day-required')
            );
        }

        if ($cadence === SettlementCadence::MONTHLY) {
            if ($closingDay < 1 || $closingDay > 28) {
                throw new \InvalidArgumentException(
                    __('settlementpayout::app.errors.invalid-month-day')
                );
            }
        } else { // weekly / biweekly: weekday 1..7
            if ($closingDay < 1 || $closingDay > 7) {
                throw new \InvalidArgumentException(
                    __('settlementpayout::app.errors.invalid-weekday')
                );
            }
        }
    }
}
