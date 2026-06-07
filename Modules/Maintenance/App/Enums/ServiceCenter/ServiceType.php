<?php

namespace Modules\Maintenance\App\Enums\ServiceCenter;

enum ServiceType: int
{
    case PERIODIC = 1;
    case CRITICAL = 2;
    case BOTH = 3;

    /**
     * Get a human-readable label for the service type.
     */
    public function label(): string
    {
        return match ($this) {
            self::PERIODIC => __('maintenance::app.service_type.periodic'),
            self::CRITICAL => __('maintenance::app.service_type.critical'),
            self::BOTH => __('maintenance::app.service_type.both'),
            default => __('maintenance::app.service_type.unknown'),
        };
    }

    /**
     * Get the integer value of the service type.
     */
    public function value(): int
    {
        return $this->value;
    }

    /**
     * Get all service types as [value => label] associative array.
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
     * Get the ServiceType enum from a given value.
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
     * Get all ServiceType values as an array.
     */
    public static function values(): array
    {
        return array_map(fn ($case) => $case->value, self::cases());
    }
}
