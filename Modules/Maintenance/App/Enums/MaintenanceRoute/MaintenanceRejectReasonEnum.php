<?php

namespace Modules\Maintenance\App\Enums\MaintenanceRoute;

enum MaintenanceRejectReasonEnum: int
{
    case OUT_OF_SCOPE = 1;
    case LACK_OF_INFORMATION = 2;
    case DUPLICATE_REQUEST = 3;
    case BUDGET_CONSTRAINT = 4;
    case SCHEDULE_CONFLICT = 5;
    case OTHER = 6;

    /**
     * Get a human-readable label for the reject reason.
     */
    public function label(): string
    {
        $translationKey = sprintf(
            'maintenance::app.maintenance_routes.reject_reasons.%s',
            strtolower($this->name)
        );

        return __($translationKey);
    }

    /**
     * Get all reject reasons as [value => label] associative array.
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
        return array_map(static fn (self $c) => $c->value, self::cases());
    }
}
