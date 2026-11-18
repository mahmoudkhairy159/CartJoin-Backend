<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum CouponTypeCode: int
{
    use IntegerEnumNames;

    case PERCENTAGE = 1;
    case FIXED = 2;
    case FREE_SHIPPING = 3;
}
