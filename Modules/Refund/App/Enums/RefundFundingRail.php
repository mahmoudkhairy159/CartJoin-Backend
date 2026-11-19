<?php

declare(strict_types=1);

namespace Modules\Refund\App\Enums;

enum RefundFundingRail: int
{
    case EXTERNAL = 1;
    case WALLET = 2;
    case GIFT_CARD = 3;
}
