<?php

declare(strict_types=1);

namespace Modules\Core\App\Enums;

enum WeekDay: int
{
    case Sunday = 1;
    case Monday = 2;
    case Tuesday = 3;
    case Wednesday = 4;
    case Thursday = 5;
    case Friday = 6;
    case Saturday = 7;

    public function label(): string
    {
        return __('core::app.weekdays.'.strtolower($this->name));
    }

    /**
     * Standard backed-enum helper set (Constitution Principle III convention).
     * Mirrors Modules/BaseModule/App/Enums/LocaleEnum.php so WeekDay behaves
     * like every other platform enum for validation/seed/seeding tooling.
     *
     * @return int[]
     */
    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return string[]
     */
    public static function getNames(): array
    {
        return array_column(self::cases(), 'name');
    }

    /**
     * @return array<string, int>
     */
    public static function toArray(): array
    {
        return array_combine(
            array_column(self::cases(), 'name'),
            array_column(self::cases(), 'value')
        );
    }

    public static function isValidValue(int $value): bool
    {
        return in_array($value, self::getValues(), true);
    }

    public static function isValidName(string $name): bool
    {
        return in_array($name, self::getNames(), true);
    }

    public static function options(): array
    {
        return array_map(
            fn ($day) => ['value' => $day->value, 'label' => $day->label()],
            self::cases()
        );
    }

    /**
     * Convert Carbon dayOfWeek (Sunday=0 ... Saturday=6) to WeekDay enum.
     */
    public static function fromCarbonDayOfWeek(int $carbonDayOfWeek): self
    {
        return self::from($carbonDayOfWeek + 1);
    }
}
