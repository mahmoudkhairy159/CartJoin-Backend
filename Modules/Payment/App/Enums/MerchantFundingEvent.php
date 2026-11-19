<?php

declare(strict_types=1);

namespace Modules\Payment\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum MerchantFundingEvent: int
{
    use IntegerEnumNames;
    case PAYMENT_CAPTURE = 1;
    case ORDER_SETTLEMENT = 2;
}
