<?php

declare(strict_types=1);

namespace Modules\Payment\App\Reconciliation;

use Modules\Core\App\Enums\IntegerEnumNames;

enum ReconciliationState: int
{
    use IntegerEnumNames;

    case OPEN = 1;
    case WAITING_FOR_EVIDENCE = 2;
    case CHECKING = 3;
    case NEEDS_REVIEW = 4;
    case RESOLVED = 5;
}
