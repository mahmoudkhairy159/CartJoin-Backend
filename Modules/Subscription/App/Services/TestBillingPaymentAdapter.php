<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use Illuminate\Validation\ValidationException;
use Modules\Subscription\App\Contracts\BillingPaymentAdapterInterface;
use Modules\Subscription\App\Models\SubscriptionInvoice;
use Modules\Subscription\App\Support\BillingEnvironment;

final class TestBillingPaymentAdapter implements BillingPaymentAdapterInterface
{
    public function simulate(SubscriptionInvoice $invoice, string $eventId, bool $succeeded): array
    {
        if (! BillingEnvironment::testPaymentsAvailable() || ! $invoice->is_test) {
            throw ValidationException::withMessages(['payment' => __('subscription::billing.test_payment_unavailable')]);
        }

        return ['tenant_id' => $invoice->tenant_id, 'invoice_id' => $invoice->id, 'provider' => 'test', 'event_id' => $eventId,
            'currency_code' => $invoice->currency_code, 'amount' => $invoice->total, 'succeeded' => $succeeded];
    }
}
