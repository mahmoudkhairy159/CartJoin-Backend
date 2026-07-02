<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Enums;

enum SupportTicketVisibility: int
{
    case PUBLIC = 1;
    case INTERNAL = 2;

    public function label(): string
    {
        return match ($this) {
            self::PUBLIC => __('supportticket::app.support-tickets.visibility.public'),
            self::INTERNAL => __('supportticket::app.support-tickets.visibility.internal'),
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
