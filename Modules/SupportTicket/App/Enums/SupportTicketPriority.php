<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Enums;

enum SupportTicketPriority: int
{
    case LOW = 1;
    case NORMAL = 2;
    case HIGH = 3;
    case URGENT = 4;

    public function label(): string
    {
        return match ($this) {
            self::LOW => __('supportticket::app.support-tickets.priority.low'),
            self::NORMAL => __('supportticket::app.support-tickets.priority.normal'),
            self::HIGH => __('supportticket::app.support-tickets.priority.high'),
            self::URGENT => __('supportticket::app.support-tickets.priority.urgent'),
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
}
