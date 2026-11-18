<?php

declare(strict_types=1);

namespace Modules\Payment\App\Exceptions;

final class PhysicalPaymentTermsFrozen extends \InvalidArgumentException
{
    public function __construct()
    {
        parent::__construct(__('payment::app.payment-terms-frozen'));
    }
}
