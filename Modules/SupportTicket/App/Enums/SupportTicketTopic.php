<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Enums;

enum SupportTicketTopic: int
{
    case GENERAL = 1;
    case ORDER = 2;
    case PAYMENT = 3;
    case RETURN = 4;

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return __('supportticket::app.topics.'.strtolower($this->name));
    }
}
