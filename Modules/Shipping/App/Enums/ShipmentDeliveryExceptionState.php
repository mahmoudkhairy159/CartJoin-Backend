<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Enums;

enum ShipmentDeliveryExceptionState: int
{
    case ATTEMPT_FAILED = 1;
    case RETURNED_TO_SENDER = 2;
    case CANCELLED = 3;
    case TERMINATED = 4;
    case LOST = 5;
    case DAMAGED = 6;
    case INVESTIGATING = 7;
    case ACTION_REQUIRED = 8;
    case ON_HOLD = 9;
    case TRACKING_CONFLICT = 10;

    public function code(): string
    {
        return strtolower($this->name);
    }
}
