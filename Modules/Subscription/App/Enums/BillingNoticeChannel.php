<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Enums;

enum BillingNoticeChannel: int
{
    case IN_APP = 1;
    case EMAIL = 2;
}
