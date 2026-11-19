<?php

declare(strict_types=1);

namespace Modules\Order\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum BuyerOrderChangeDecision: int
{
    use IntegerEnumNames;

    case PENDING = 1;
    case APPROVED = 2;
    case DECLINED = 3;
}
