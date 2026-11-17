<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Modules\Subscription\App\Models\SubscriptionInvoice;

interface BillingPaymentAdapterInterface
{
    /** Trusted adapter evidence; never trust a buyer-supplied amount/currency. */
    public function simulate(SubscriptionInvoice $invoice, string $eventId, bool $succeeded): array;
}
