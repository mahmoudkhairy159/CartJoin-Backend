<?php

declare(strict_types=1);

namespace Modules\Commission\App\Exceptions;

class DuplicateCommissionException extends CommissionConfigurationException
{
    public function __construct(public readonly int $orderItemId)
    {
        parent::__construct(__('commission::app.errors.duplicate-commission').' [order_item_id='.$orderItemId.']');
    }
}
