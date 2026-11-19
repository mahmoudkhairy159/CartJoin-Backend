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
    /**
     * Resolve the period that most recently closed (i.e. the one currently
     * due for generation), or null for manual cadence / no closing day.
     */
    public function duePeriod(TenantVendorSettlementSetting $setting): ?SettlementPeriod
    {
        if ($setting->cadence === SettlementCadence::MANUAL || $setting->closing_day === null) {
            return null;
        }

        return match ($setting->cadence) {
            SettlementCadence::WEEKLY => $this->dueWeekly($setting, 1),
            SettlementCadence::BIWEEKLY => $this->dueWeekly($setting, 2),
            SettlementCadence::MONTHLY => $this->dueMonthly($setting),
            default => null,
        };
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

    /**
     * Weekly / biweekly due period. Find the most recent closing boundary at
     * or before now and return the [boundary - cadenceLength, boundary) window.
     */
    private function dueWeekly(TenantVendorSettlementSetting $setting, int $weeksPerPeriod): SettlementPeriod
    {
        $tz = new DateTimeZone($setting->timezone);
        $now = CarbonImmutable::now($tz);
        $closingDay = (int) $setting->closing_day; // 1 (Mon) .. 7 (Sun)

        // Most recent closing boundary <= now (Carbon: 1=Mon..7=Sun; ISO-8601).
        $currentWeekday = (int) $now->format('N');
        $daysSinceClose = ($currentWeekday - $closingDay + 7) % 7;
        $boundary = $now->startOfDay()->subDays($daysSinceClose);

        // Step back to the previous boundary if today is the closing day but
        // we haven't reached the close-of-day yet — the current period is not
        // due until the boundary passes.
        if ($daysSinceClose === 0 && $now->lessThan($boundary)) {
            $boundary = $boundary->subWeeks($weeksPerPeriod);
        }

        $start = $boundary->subWeeks($weeksPerPeriod);

        return new SettlementPeriod(
            start: $start->setTimezone('UTC')->toIso8601String(),
            end: $boundary->setTimezone('UTC')->toIso8601String(),
            timezone: $setting->timezone,
        );
    }

    /**
     * Monthly due period: most recent month-day boundary (1..28).
     */
    private function dueMonthly(TenantVendorSettlementSetting $setting): SettlementPeriod
    {
        $tz = new DateTimeZone($setting->timezone);
        $now = CarbonImmutable::now($tz);
        $closingDay = (int) $setting->closing_day;

        // Build this month's boundary; if it is in the future, step back a month.
        $boundary = $now->setDay(min($closingDay, (int) $now->daysInMonth))->startOfDay();
        if ($boundary->greaterThan($now)) {
            $boundary = $boundary->subMonth();
            $boundary = $boundary->setDay(min($closingDay, (int) $boundary->daysInMonth));
        }

        $start = $boundary->copy()->subMonth();

        return new SettlementPeriod(
            start: $start->setTimezone('UTC')->toIso8601String(),
            end: $boundary->setTimezone('UTC')->toIso8601String(),
            timezone: $setting->timezone,
        );
    }
}
