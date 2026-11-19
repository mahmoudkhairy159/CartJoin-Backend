<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Observers;

use Modules\Subscription\App\Contracts\BillingNoticeServiceInterface;
use Modules\Subscription\App\Models\SubscriptionAuditEntry;

final class SubscriptionAuditObserver
{
    public function created(SubscriptionAuditEntry $entry): void
    {
        app(BillingNoticeServiceInterface::class)->recordAudit((int) $entry->tenant_id, (int) $entry->id, $entry->action, $entry->data);
    }
}
