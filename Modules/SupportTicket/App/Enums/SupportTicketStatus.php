<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Enums;

enum SupportTicketStatus: int
{
    case SUBMITTED = 1;
    case REVIEWING = 2;
    case RESOLVED = 3;
    case REJECTED = 4;

    public function label(): string
    {
        return match ($this) {
            self::SUBMITTED => __('supportticket::app.support-tickets.status.submitted'),
            self::REVIEWING => __('supportticket::app.support-tickets.status.reviewing'),
            self::RESOLVED => __('supportticket::app.support-tickets.status.resolved'),
            self::REJECTED => __('supportticket::app.support-tickets.status.rejected'),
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
