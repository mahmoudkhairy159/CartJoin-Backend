<?php

namespace Modules\Maintenance\App\Enums\Emergency;

enum EmergencyPriority: int
{
    case LOW = 1;
    case MEDIUM = 2;
    case HIGH = 3;
    case CRITICAL = 4;

    /**
     * Get a human-readable label for the emergency priority.
     */
    public function label(): string
    {
        return match ($this) {
            self::LOW => __('maintenance::app.emergency.priority.low'),
            self::MEDIUM => __('maintenance::app.emergency.priority.medium'),
            self::HIGH => __('maintenance::app.emergency.priority.high'),
            self::CRITICAL => __('maintenance::app.emergency.priority.critical'),
            default => __('maintenance::app.emergency.priority.unknown'),
        };
    }

    /**
     * Get the integer value of the emergency priority.
     */
    public function value(): int
    {
        return $this->value;
    }

    /**
     * Get all emergency priorities as [value => label] associative array.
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
     * Get the EmergencyPriority enum from a given value.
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
     * Get all EmergencyPriority values as an array.
     */
    public static function values(): array
    {
        return array_map(fn ($case) => $case->value, self::cases());
    }
}
