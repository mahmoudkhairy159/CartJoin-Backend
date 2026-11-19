<?php

declare(strict_types=1);

namespace Modules\Review\App\Enums;

enum ReviewReminderStatus: int
{
    use ReminderEnumHelpers;

    case PENDING = 1;
    case IN_APP_AVAILABLE = 2;
    case ACCEPTED_TEST = 3;
    case SUPPRESSED = 4;
    case RETRY = 5;
    case ATTENTION = 6;
    case EXPIRED = 7;
}
