<?php

namespace Modules\Maintenance\App\Enums\CarWash;

enum CarWashStatus: int
{
    case INACTIVE = 0;
    case ACTIVE = 1;

    /**
     * Get a human-readable label for the status.
     */
    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => __('maintenance::app.car_washes.active'),
            self::INACTIVE => __('maintenance::app.car_washes.inactive'),
        };
    }

    /**
     * Get the integer value of the status.
     */
    public function value(): int
    {
        return $this->value;
    }

    /**
     * Get all statuses as [value => label] associative array.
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
     * Get the enum from a given value.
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

    /**
     * Get all values as an array.
     */
    public static function values(): array
    {
        return array_map(fn ($case) => $case->value, self::cases());
    }
}

