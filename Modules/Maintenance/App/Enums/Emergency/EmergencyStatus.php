<?php

namespace Modules\Maintenance\App\Enums\Emergency;

enum EmergencyStatus: int
{
    case OPEN = 1;
    case ACKNOWLEDGED = 2;
    case IN_PROGRESS = 3;
    case RESOLVED = 4;

    /**
     * Get a human-readable label for the emergency status.
     */
    public function label(): string
    {
        return match ($this) {
            self::OPEN => __('maintenance::app.emergency.status.open'),
            self::ACKNOWLEDGED => __('maintenance::app.emergency.status.acknowledged'),
            self::IN_PROGRESS => __('maintenance::app.emergency.status.in_progress'),
            self::RESOLVED => __('maintenance::app.emergency.status.resolved'),
            default => __('maintenance::app.emergency.status.unknown'),
        };
    }

    /**
     * Get the integer value of the emergency status.
     */
    public function value(): int
    {
        return $this->value;
    }

    /**
     * Get all emergency statuses as [value => label] associative array.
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
     * Get the EmergencyStatus enum from a given value.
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
     * Get all EmergencyStatus values as an array.
     */
    public static function values(): array
    {
        return array_map(fn ($case) => $case->value, self::cases());
    }
}

