<?php

declare(strict_types=1);

namespace Modules\Order\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum OrderAddressTypeCode: int
{
    use IntegerEnumNames;

    case SHIPPING = 1;
    case BILLING = 2;
}
