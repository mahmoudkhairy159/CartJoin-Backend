<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Enums;

enum SupportTicketActivityType: int
{
    case CREATED = 1;
    case PUBLIC_REPLY = 2;
    case INTERNAL_NOTE = 3;
    case STATUS_CHANGED = 4;
    case ASSIGNED = 5;
    case PRIORITY_CHANGED = 6;
    case ESCALATED = 7;
    case ROUTED = 8;
    case SLA_BREACHED = 9;
    case SUBJECT_CHANGED = 10;
    case FOLLOWED_UP = 11;
}
