<?php

declare(strict_types=1);

namespace Modules\Order\App\Contracts;

use Modules\Order\App\Models\Order;

/**
 * Consumer-owned port for Payment (051) to bind to.
 *
 * Order defines this interface because Payment does not exist yet.
 * When 051-payment implements a concrete PaymentService, it binds to
 * this interface in its own ServiceProvider.
 */
interface PaymentInitiatorInterface
{
    /**
     * Initiate payment for the given order.
     *
     * @return \Modules\Order\App\DTOs\PaymentInitiationResult
     *
     * @throws \RuntimeException
     */
    public function initiate(Order $order): \Modules\Order\App\DTOs\PaymentInitiationResult;
}
