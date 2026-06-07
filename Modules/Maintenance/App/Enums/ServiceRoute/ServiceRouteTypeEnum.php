<?php

namespace Modules\Maintenance\App\Enums\ServiceRoute;

enum ServiceRouteTypeEnum: int
{
    case FUEL = 1;
    case CARWASH = 2;
    case OFFICE = 3;

    /**
     * Get a human-readable label for the type.
     */
    public function label(): string
    {
        return match ($this) {
            self::FUEL => __('maintenance::app.service_routes.types.fuel'),
            self::CARWASH => __('maintenance::app.service_routes.types.carwash'),
            self::OFFICE => __('maintenance::app.service_routes.types.office'),
        };
    }

    /**
     * Get all types as [value => label] associative array.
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

    public static function values(): array
    {
        return array_map(static fn (self $c) => $c->value, self::cases());
    }

    /**
     * Get the destination model class that corresponds to this route type.
     */
    public function destinationModelClass(): string
    {
        return match ($this) {
            self::FUEL => 'Modules\\Maintenance\\App\\Models\\GasStation',
            self::CARWASH => 'Modules\\Maintenance\\App\\Models\\CarWash',
            self::OFFICE => 'Modules\\Maintenance\\App\\Models\\Office',
        };
    }
}
