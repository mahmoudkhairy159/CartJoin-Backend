<?php

declare(strict_types=1);

namespace Modules\Core\App\Enums;

enum UploadSessionStatus: int
{
    use IntegerEnumNames;

    case OPEN = 1;
    case COMMITTED = 2;
    case ROLLED_BACK = 3;
    case EXPIRED = 4;
}
