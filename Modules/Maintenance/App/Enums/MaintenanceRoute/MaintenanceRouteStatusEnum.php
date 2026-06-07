<?php

namespace Modules\Maintenance\App\Enums\MaintenanceRoute;

enum MaintenanceRouteStatusEnum: int
{
    case PENDING = 0;
    case APPROVED = 1;
    case REJECTED = 2;
    case IN_PROGRESS = 3;
    case COMPLETED = 4;
    case CANCELLED = 5;

    /**
     * Get a human-readable label for the status.
     */
    public function label(): string
    {
        return match ($this) {
            self::PENDING => __('maintenance::app.maintenance_routes.statuses.pending'),
            self::APPROVED => __('maintenance::app.maintenance_routes.statuses.approved'),
            self::REJECTED => __('maintenance::app.maintenance_routes.statuses.rejected'),
            self::IN_PROGRESS => __('maintenance::app.maintenance_routes.statuses.in_progress'),
            self::COMPLETED => __('maintenance::app.maintenance_routes.statuses.completed'),
            self::CANCELLED => __('maintenance::app.maintenance_routes.statuses.cancelled'),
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
