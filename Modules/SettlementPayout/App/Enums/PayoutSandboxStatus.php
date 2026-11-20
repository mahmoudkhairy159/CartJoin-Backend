<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Enums;

enum PayoutSandboxStatus: int
{
    case QUEUED = 1;
    case UNKNOWN = 2;
    case PENDING = 3;
    case CREDITED = 4;
    case REFUSED = 5;
    case RETURNED = 6;
}
