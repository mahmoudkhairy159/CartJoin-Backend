<?php

declare(strict_types=1);

namespace Modules\Reports\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

/** Closed period granularity set; wire strings map at the HTTP boundary. */
enum ReportGranularity: int
{
    use IntegerEnumNames;

    case DAILY = 1;
    case WEEKLY = 2;
    case MONTHLY = 3;
}
