<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Enums;

enum BillingNoticeMode: int
{
    case IN_APP = 1;
    case IN_APP_AND_EMAIL = 2;
}
