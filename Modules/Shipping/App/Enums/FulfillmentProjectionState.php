<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum FulfillmentProjectionState: int
{
    use IntegerEnumNames;

    case PENDING = 1;
    case BLOCKED = 2;
    case COMPLETE = 3;
    case RETRY = 4;
    case ATTENTION = 5;
}
