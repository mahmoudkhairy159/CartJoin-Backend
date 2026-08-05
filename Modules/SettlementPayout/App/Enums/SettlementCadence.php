<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

/**
 * How often a tenant-vendor relationship closes a settlement period.
 *
 *  weekly   ── closing_day is a weekday (1=Mon .. 7=Sun)
 *  biweekly ── closing_day is a weekday, every other week
 *  monthly  ── closing_day is a month day (1..28)
 *  manual   ── no automatic period; generated on demand
 */
enum SettlementCadence: int
{
    case WEEKLY = 1;
    case BIWEEKLY = 2;
    case MONTHLY = 3;
    case MANUAL = 4;

    public function label(): string
    {
        return match ($this) {
            self::WEEKLY => __('settlementpayout::app.cadence.weekly'),
            self::BIWEEKLY => __('settlementpayout::app.cadence.biweekly'),
            self::MONTHLY => __('settlementpayout::app.cadence.monthly'),
            self::MANUAL => __('settlementpayout::app.cadence.manual'),
        };
    }

    /**
     * Cadences that are driven by the scheduler (i.e. not manual).
     */
    public static function scheduled(): array
    {
        return [
            self::WEEKLY->value,
            self::BIWEEKLY->value,
            self::MONTHLY->value,
        ];
    }

    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value'),
        );
    }

    public static function isValidValue(int|string $value): bool
    {
        if (! is_numeric($value)) {
            return false;
        }

        return in_array((int) $value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public static function values(): array
    {
        return self::getValues();
    }

    public static function labels(): array
    {
        return array_map(fn (self $case) => $case->label(), self::cases());
    }
}
