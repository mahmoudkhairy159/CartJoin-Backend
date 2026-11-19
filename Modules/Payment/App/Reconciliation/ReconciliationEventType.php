<?php

declare(strict_types=1);

namespace Modules\Payment\App\Reconciliation;

use Modules\Core\App\Enums\IntegerEnumNames;

enum ReconciliationEventType: int
{
    use IntegerEnumNames;

    case OPENED = 1;
    case ASSIGNED = 2;
    case CHECK_REQUESTED = 3;
    case EVIDENCE_SUBMITTED = 4;
    case REPLACEMENT_REQUESTED = 5;
    case EVIDENCE_APPLIED = 6;
    case CHECK_COMPLETED = 7;
    case RESOLVED = 8;
}
