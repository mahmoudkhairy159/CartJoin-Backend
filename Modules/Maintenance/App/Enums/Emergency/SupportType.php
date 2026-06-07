<?php

namespace Modules\Maintenance\App\Enums\Emergency;

enum SupportType: int
{
    case MECHANIC = 1;
    case MEDICAL = 2;
    case DRIVER = 3;
    case OTHER = 4;

    /**
     * Get a human-readable label for the support type.
     */
    public function label(): string
    {
        return match ($this) {
            self::MECHANIC => __('maintenance::app.emergency.support_type.mechanic'),
            self::MEDICAL => __('maintenance::app.emergency.support_type.medical'),
            self::DRIVER => __('maintenance::app.emergency.support_type.driver'),
            self::OTHER => __('maintenance::app.emergency.support_type.other'),
            default => __('maintenance::app.emergency.support_type.unknown'),
        };
    }

    /**
     * Get the integer value of the support type.
     */
    public function value(): int
    {
        return $this->value;
    }

    /**
     * Get all support types as [value => label] associative array.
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
     * Get the SupportType enum from a given value.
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
     * Get all SupportType values as an array.
     */
    public static function values(): array
    {
        return array_map(fn ($case) => $case->value, self::cases());
    }
}

