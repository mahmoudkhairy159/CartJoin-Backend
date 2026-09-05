<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Contracts;

use Modules\Invoice\App\DTOs\PaymentInitiationResult;
use Modules\Invoice\App\Models\Invoice;

/**
 * Consumer-owned port for Payment (051) to bind to.
 *
 * Order defines this interface; Payment binds to it in its own
 * ServiceProvider.
 *
 * 079-multi-vendor-checkout: initiates against the umbrella Invoice, not a
 * single Order — one checkout produces N vendor-split orders under one
 * invoice, and exactly one payment charges the invoice's grand total.
 */
interface PaymentInitiatorInterface
{
    /**
     * Initiate payment for the given invoice.
     *
     * @param  string|null  $provider  Buyer-selected payment method / gateway
     *                                 provider key; null lets Payment pick
     *                                 the tenant's default gateway.
     *
     * @throws \RuntimeException
     */
    public function initiate(Invoice $invoice, ?string $provider = null): PaymentInitiationResult;
}
