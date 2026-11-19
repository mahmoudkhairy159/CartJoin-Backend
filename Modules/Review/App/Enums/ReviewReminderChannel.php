<?php

declare(strict_types=1);

namespace Modules\Review\App\Enums;

enum ReviewReminderChannel: int
{
    use ReminderEnumHelpers;

    case IN_APP = 1;
    case SMS_TEST = 2;
}
