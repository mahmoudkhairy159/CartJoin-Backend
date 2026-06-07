<?php

namespace Modules\Core\App\Enums;

enum SupportTicketStatus: int
{
    case SUBMITTED = 1;
    case REVIEWING = 2;
    case RESOLVED = 3;
    case REJECTED = 4;

    public function label(): string
    {
        return match ($this) {
            self::SUBMITTED => __('core::app.support-tickets.status.submitted'),
            self::REVIEWING => __('core::app.support-tickets.status.reviewing'),
            self::RESOLVED => __('core::app.support-tickets.status.resolved'),
            self::REJECTED => __('core::app.support-tickets.status.rejected'),
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function labels(): array
    {
        return array_map(fn ($case) => $case->label(), self::cases());
    }

    public static function fromValue(string $value): ?self
    {
        return self::cases()[$value] ?? null;
    }
}
