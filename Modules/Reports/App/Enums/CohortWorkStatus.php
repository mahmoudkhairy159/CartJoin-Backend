<?php

declare(strict_types=1);

namespace Modules\Reports\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum CohortWorkStatus: int
{
    use IntegerEnumNames;
    case QUEUED = 1;
    case PROCESSING = 2;
    case READY = 3;
    case FAILED = 4;
}
