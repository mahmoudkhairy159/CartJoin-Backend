<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Observers;

use Modules\Subscription\App\Contracts\BillingNoticeServiceInterface;
use Modules\Subscription\App\Models\SubscriptionAuditEntry;

final class SubscriptionAuditObserver
{
    public function created(SubscriptionAuditEntry $entry): void
    {
        if (in_array($entry->action, ['enrolled', 'change_confirmed', 'test_payment_declined', 'test_payment_paid', 'paid_unprovisioned', 'paid_invoice_reconciled', 'cancellation_scheduled', 'cancellation_revoked', 'cancelled', 'sales_restricted', 'renewal_due', 'scheduled_change_blocked', 'merchant_provisioned'], true)) {
            app(BillingNoticeServiceInterface::class)->enqueue((int) $entry->tenant_id, 'audit:'.$entry->id, $entry->action, $entry->data);
        }
    }
}
