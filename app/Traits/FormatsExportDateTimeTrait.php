<?php

declare(strict_types=1);

namespace App\Traits;

use Carbon\Carbon;

/**
 * Provides consistent datetime/date formatting for Maatwebsite Excel export classes.
 *
 * Contract
 * --------
 * All datetime values in the database are stored in UTC. This trait converts
 * each value to the requester's local timezone (read from the X-Timezone header
 * via the SetTimezone middleware) before writing it into the export file.
 *
 * Fallback timezone: Africa/Cairo (matches SetTimezone middleware default).
 *
 * Usage
 * -----
 * Add `use FormatsExportDateTimeTrait;` to any export class.
 * Then call `$this->formatDateTime($model->some_at)` in map().
 */
trait FormatsExportDateTimeTrait
{
    /**
     * Resolve the display timezone from the current HTTP request.
     *
     * This is read once per format call; no caching is needed because
     * the value comes from a plain array lookup on the request attributes bag.
     */
    private function exportTimezone(): string
    {
        return request()->attributes->get('timezone') ?? 'Africa/Cairo';
    }

    /**
     * Format a datetime as "Y-m-d H:i:s" in the request timezone.
     *
     * Accepts a Carbon instance (from any cast), a datetime string, or null.
     * Returns 'N/A' for null.
     */
    protected function formatDateTime(mixed $dateTime): string
    {
        if ($dateTime === null) {
            return 'N/A';
        }

        return Carbon::parse($dateTime)
            ->setTimezone($this->exportTimezone())
            ->format('Y-m-d H:i:s');
    }

    /**
     * Format a datetime as ISO 8601 with timezone offset in the request timezone.
     *
     * Example output: 2025-03-10T10:00:00+04:00
     * Returns 'N/A' for null.
     */
    protected function formatDateTimeISO(mixed $dateTime): string
    {
        if ($dateTime === null) {
            return 'N/A';
        }

        return Carbon::parse($dateTime)
            ->setTimezone($this->exportTimezone())
            ->format('Y-m-d\TH:i:sP');
    }

    /**
     * Format a date (or datetime) as "Y-m-d" in the request timezone.
     *
     * Useful for date-only columns such as created_at-derived report dates.
     * Returns 'N/A' for null.
     */
    protected function formatDate(mixed $dateTime): string
    {
        if ($dateTime === null) {
            return 'N/A';
        }

        return Carbon::parse($dateTime)
            ->setTimezone($this->exportTimezone())
            ->format('Y-m-d');
    }

    /**
     * Format a time (or datetime) as "H:i:s" in the request timezone.
     *
     * Useful for time-only columns such as start_time or end_time.
     * Returns 'N/A' for null or empty.
     */
    protected function formatTime(mixed $dateTime): string
    {
        if ($dateTime === null || $dateTime === '') {
            return 'N/A';
        }

        try {
            return Carbon::parse($dateTime)
                ->setTimezone($this->exportTimezone())
                ->format('H:i:s');
        } catch (\Throwable) {
            return 'N/A';
        }
    }
}
