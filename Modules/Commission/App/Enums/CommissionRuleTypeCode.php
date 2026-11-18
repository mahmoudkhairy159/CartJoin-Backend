<?php

declare(strict_types=1);

namespace Modules\Commission\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum CommissionRuleTypeCode: int
{
    use IntegerEnumNames;

    case PERCENTAGE = 1;
    case FIXED = 2;
}
