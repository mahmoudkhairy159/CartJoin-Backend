<?php

declare(strict_types=1);

namespace Modules\Commission\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum CommissionRuleStatusCode: int
{
    use IntegerEnumNames;

    case ACTIVE = 1;
    case INACTIVE = 2;
}
