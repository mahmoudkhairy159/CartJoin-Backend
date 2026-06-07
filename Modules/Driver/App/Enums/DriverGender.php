<?php

namespace Modules\Driver\App\Enums;

enum DriverGender: int
{
    case MALE = 1;
    case FEMALE = 2;

    /**
     * Get a human-readable label for the gender.
     */
    public function label(): string
    {
        return match ($this) {
            self::MALE => __('driver::app.gender.male'),
            self::FEMALE => __('driver::app.gender.female'),
        };
    }

    /**
     * Get all gender values as array.
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Get all gender labels as an associative array [value => label].
     */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::cases() as $case) {
            $labels[$case->value] = $case->label();
        }

        return $labels;
    }

    /**
     * Get the DriverGender enum from value.
     */
    public static function fromValue(int $value): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->value === $value) {
                return $case;
            }
        }

        return null;
    }
}
