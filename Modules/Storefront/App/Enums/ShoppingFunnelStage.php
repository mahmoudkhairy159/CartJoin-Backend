<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum ShoppingFunnelStage: int
{
    use IntegerEnumNames;
    case PRODUCT_VIEWED = 1;
    case ITEM_ADDED = 2;
    case CHECKOUT_SUBMITTED = 3;
    case PURCHASE_PLACED = 4;
}
