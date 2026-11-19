<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Exceptions;

use RuntimeException;

final class NewPurchasesUnavailableException extends RuntimeException
{
    public const REASON = 'new_purchases_unavailable';

    public function __construct()
    {
        parent::__construct(__('subscription::app.checkout-unavailable'));
    }
}
