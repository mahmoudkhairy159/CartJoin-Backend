<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum WalletReviewRunStatus: int
{
    use IntegerEnumNames;

    case QUEUED = 1;
    case RUNNING = 2;
    case COMPLETED = 3;
    case FAILED = 4;
}
