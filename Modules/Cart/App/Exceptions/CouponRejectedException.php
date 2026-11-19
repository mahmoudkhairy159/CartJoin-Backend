<?php

declare(strict_types=1);

namespace Modules\Cart\App\Exceptions;

use Modules\Coupon\App\Enums\CouponRejectionReason;

final class CouponRejectedException extends \RuntimeException
{
    public function __construct(public readonly CouponRejectionReason $reason)
    {
        parent::__construct($reason->label());
    }
}
