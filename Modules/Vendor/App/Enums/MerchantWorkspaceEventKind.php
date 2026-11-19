<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum MerchantWorkspaceEventKind: int
{
    use IntegerEnumNames;

    case JOINED = 1;
    case APPROVED = 2;
    case SUSPENDED = 3;
    case REJECTED = 4;
    case PENDING = 5;
    case BASELINE_PROVEN = 6;
}
