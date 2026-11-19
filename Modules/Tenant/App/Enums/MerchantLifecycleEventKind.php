<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum MerchantLifecycleEventKind: int
{
    use IntegerEnumNames;

    case CREATED = 1;
    case OWNER_ACCESS = 2;
    case PROVISIONED = 3;
    case ACTIVE_CHANGED = 4;
    case MODE_CHANGED = 5;
}
