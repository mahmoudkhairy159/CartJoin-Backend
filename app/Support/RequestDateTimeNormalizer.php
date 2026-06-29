<?php

declare(strict_types=1);

namespace App\Support;

use App\Casts\RequestTimezone;
use App\Http\Middleware\SetTimezone;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use DateTimeInterface;

/**
 * Normalizes request datetime strings for storage and scheduling checks.
 *
 * Contract:
 * - Values with an explicit timezone (ISO-8601 with "Z" or numeric offset) are parsed as that instant and stored/compared in UTC.
 * - Naive datetime strings (no offset) are interpreted in the request timezone from {@see SetTimezone}
 *   (X-Timezone header, fallback Africa/Cairo), matching wall-clock payloads in form requests.
 * - API responses remain UTC; clients convert for display using their local timezone.
 */
final class RequestDateTimeNormalizer
{
    public static function requestTimezone(): string
    {
        $tz = request()->attributes->get('timezone');

        if (! is_string($tz) || $tz === '') {
            return 'Africa/Cairo';
        }

        try {
            new \DateTimeZone($tz);
        } catch (\Exception) {
            return 'UTC';
        }

        return $tz;
    }

    public static function normalizeToUtc(?string $requestTimezone, mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            return $value->copy()->utc();
        }

        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->utc();
        }

        $str = trim((string) $value);

        if ($str === '') {
            return null;
        }

        if (self::hasExplicitUtcOrOffset($str)) {
            return Carbon::parse($str)->utc();
        }

        $tz = $requestTimezone ?? 'UTC';

        try {
            new \DateTimeZone($tz);
        } catch (\Exception) {
            $tz = 'UTC';
        }

        return Carbon::parse($str, $tz)->utc();
    }

    public static function toUtcDatabaseString(?string $requestTimezone, mixed $value): ?string
    {
        $carbon = self::normalizeToUtc($requestTimezone, $value);

        return $carbon?->format('Y-m-d H:i:s');
    }

    /**
     * Combine a date string and a time value into a single naive datetime string
     * interpreted in the given timezone.
     *
     * The result contains NO timezone marker so it can be:
     * - Fed into {@see normalizeToUtc()} for UTC conversion.
     * - Stored via the {@see RequestTimezone} cast which re-parses in
     *   the request timezone and converts to UTC automatically.
     *
     * @param  string  $requestTimezone  IANA timezone (e.g. 'Africa/Cairo')
     * @param  string  $date  Date portion (e.g. '2025-01-15')
     * @param  mixed  $time  Time portion — either 'HH:mm[:ss]' or a full datetime string
     */
    public static function combineDateTime(string $requestTimezone, string $date, mixed $time): string
    {
        $dateCarbon = Carbon::parse($date);
        $timeString = (string) $time;

        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $timeString, $matches)) {
            $hour = (int) $matches[1];
            $minute = (int) $matches[2];
            $second = isset($matches[3]) ? (int) $matches[3] : 0;
        } else {
            $timeCarbon = Carbon::parse($timeString, $requestTimezone);
            $hour = $timeCarbon->hour;
            $minute = $timeCarbon->minute;
            $second = $timeCarbon->second;
        }

        return Carbon::create(
            $dateCarbon->year,
            $dateCarbon->month,
            $dateCarbon->day,
            $hour,
            $minute,
            $second,
            $requestTimezone
        )->format('Y-m-d H:i:s');
    }

    /**
     * Detect whether the string already carries an explicit UTC or numeric offset.
     *
     * Covers:
     *  - Trailing Z (case-insensitive):  "2025-01-15T14:00:00Z"
     *  - Trailing ±HH:MM:               "2025-01-15T14:00:00+02:00"
     *  - Trailing ±HHMM:                "2025-01-15T14:00:00+0200"
     */
    private static function hasExplicitUtcOrOffset(string $value): bool
    {
        // Trailing Z
        if (preg_match('/Z$/i', $value) === 1) {
            return true;
        }

        // Trailing +HH:MM / -HH:MM
        if (preg_match('/[+-]\d{2}:\d{2}$/', $value) === 1) {
            return true;
        }

        // Trailing +HHMM / -HHMM
        return preg_match('/[+-]\d{4}$/', $value) === 1;
    }
}
