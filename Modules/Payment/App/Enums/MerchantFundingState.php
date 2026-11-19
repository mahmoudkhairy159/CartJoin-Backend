<?php

declare(strict_types=1);

namespace Modules\Payment\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum MerchantFundingState: int
{
    use IntegerEnumNames;
    case QUALIFIED = 1;
    case UNPAID = 2;
    case UNKNOWN_TIME = 3;
    case UNKNOWN_PROVENANCE = 4;
    case TEST = 5;
}
