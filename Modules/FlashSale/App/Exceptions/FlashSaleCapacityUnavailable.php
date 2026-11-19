<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Exceptions;

final class FlashSaleCapacityUnavailable extends \DomainException
{
    public function __construct(public readonly int $variantId, public readonly string $reason)
    {
        parent::__construct('Flash sale allocation unavailable.');
    }
}
