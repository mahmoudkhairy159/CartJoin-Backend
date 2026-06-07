<?php

namespace Modules\Maintenance\App\Enums\ServiceRoute;

enum ServiceRouteStatusEnum: int
{
    case IN_PROGRESS = 1;
    case COMPLETED = 2;
    case CANCELLED = 3;

    /**
     * Get a human-readable label for the status.
     */
    public function label(): string
    {
        return match ($this) {
            self::IN_PROGRESS => __('maintenance::app.service_routes.statuses.in_progress'),
            self::COMPLETED => __('maintenance::app.service_routes.statuses.completed'),
            self::CANCELLED => __('maintenance::app.service_routes.statuses.cancelled'),
        };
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

    public static function values(): array
    {
        return array_map(static fn (self $c) => $c->value, self::cases());
    }
}


