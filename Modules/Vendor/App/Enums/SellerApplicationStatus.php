<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Enums;

enum SellerApplicationStatus: int
{
    case VerificationRequired = 1;
    case Pending = 2;
    case Approved = 3;
    case Rejected = 4;
}
