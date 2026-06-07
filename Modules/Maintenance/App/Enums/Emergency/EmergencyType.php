<?php

namespace Modules\Maintenance\App\Enums\Emergency;

enum EmergencyType: int
{
    case MEDICAL = 1;
    case VEHICLE = 2;
    case OTHER = 3;

    /**
     * Get a human-readable label for the emergency type.
     */
    public function label(): string
    {
        return match ($this) {
            self::MEDICAL => __('maintenance::app.emergency.type.medical'),
            self::VEHICLE => __('maintenance::app.emergency.type.vehicle'),
            self::OTHER => __('maintenance::app.emergency.type.other'),
            default => __('maintenance::app.emergency.type.unknown'),
        };
    }

    /**
     * Get the integer value of the emergency type.
     */
    public function value(): int
    {
        return $this->value;
    }

    /**
     * Get all emergency types as [value => label] associative array.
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
     * Get the EmergencyType enum from a given value.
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
     * Get all EmergencyType values as an array.
     */
    public static function values(): array
    {
        return array_map(fn ($case) => $case->value, self::cases());
    }
}

