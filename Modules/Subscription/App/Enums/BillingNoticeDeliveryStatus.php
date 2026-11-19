<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Enums;

enum BillingNoticeDeliveryStatus: int
{
    case PENDING = 1;
    case SENDING = 2;
    case SENT = 3;
    case FAILED = 4;
    case SKIPPED = 5;
    case UNCERTAIN = 6;
}
