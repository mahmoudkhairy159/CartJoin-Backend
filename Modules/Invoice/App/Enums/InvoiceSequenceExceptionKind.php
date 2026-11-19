<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Enums;

use Modules\Core\App\Enums\IntegerEnumNames;

enum InvoiceSequenceExceptionKind: int
{
    use IntegerEnumNames;

    case MISSING_COUNTER = 1;
    case ORPHAN_COUNTER = 2;
    case MISSING_RANGE = 3;
    case OUT_OF_RANGE = 4;
    case DUPLICATE_ORDINAL = 5;
    case UNCLASSIFIABLE_DOCUMENT = 6;

}
