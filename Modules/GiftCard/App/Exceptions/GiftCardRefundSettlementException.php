<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Exceptions;

use DomainException;

final class GiftCardRefundSettlementException extends DomainException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct(__('giftcard::staff.'.$reason));
    }
}
