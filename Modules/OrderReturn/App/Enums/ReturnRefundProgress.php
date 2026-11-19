<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum ReturnRefundProgress: int
{
    use IntegerEnumNames;

    case PENDING = 1;
    case PARTIAL = 2;
    case ATTENTION = 3;
    case SETTLED = 4;
}
