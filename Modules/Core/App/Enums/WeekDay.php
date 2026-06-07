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
        return __("core::app.weekdays." . strtolower($this->name));
    }

    public static function options(): array
    {
        return array_map(
            fn($day) => ['value' => $day->value, 'label' => $day->label()],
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
