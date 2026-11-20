<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Enums;

enum ShipmentDeliveryExceptionCommand: int
{
    case RECORD_RETRY = 1;
    case ASSIGN_REVIEW = 2;
    case RESOLVE_REVIEW = 3;
}
