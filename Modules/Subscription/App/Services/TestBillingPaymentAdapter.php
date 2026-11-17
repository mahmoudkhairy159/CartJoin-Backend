<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use Illuminate\Validation\ValidationException;
use Modules\Subscription\App\Contracts\BillingPaymentAdapterInterface;
use Modules\Subscription\App\Models\SubscriptionInvoice;

final class TestBillingPaymentAdapter implements BillingPaymentAdapterInterface
{
    public function simulate(SubscriptionInvoice $invoice, string $eventId, bool $succeeded): array
    {
        if (! app()->environment(['local', 'testing']) || ! config('subscription.test_adapter_enabled') || ! $invoice->is_test) {
            throw ValidationException::withMessages(['payment' => 'Test payments are available only for test invoices in local/testing environments.']);
        }

        return ['tenant_id' => $invoice->tenant_id, 'invoice_id' => $invoice->id, 'provider' => 'test', 'event_id' => $eventId,
            'currency_code' => $invoice->currency_code, 'amount' => $invoice->total, 'succeeded' => $succeeded];
    }
}
