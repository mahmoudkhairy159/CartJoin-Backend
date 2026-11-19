<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Listeners;

use Modules\Subscription\App\Contracts\MerchantBillingLifecycleWriteInterface;
use Modules\Tenant\App\Events\MerchantScopeDeleted;
use Modules\Tenant\App\Events\MerchantScopeDeleting;

/** Capture anonymous availability before cascades; persist only after actual SQL deletion. */
final class MerchantBillingLifecycleDeletionListener
{
    private array $pending = [];

    public function __construct(private readonly MerchantBillingLifecycleWriteInterface $evidence) {}

    public function deleting(MerchantScopeDeleting $event): void
    {
        unset($this->pending[$event->tenantId]);
        $capture = $this->evidence->captureScopeDeletion($event->tenantId);
        if ($capture !== null) {
            $this->pending[$event->tenantId] = $capture;
        }
    }

    public function deleted(MerchantScopeDeleted $event): void
    {
        $capture = $this->pending[$event->tenantId] ?? null;
        unset($this->pending[$event->tenantId]);
        if ($capture !== null) {
            $this->evidence->recordScopeDeletion($event->tenantId, $capture, $event->observedAt);
        }
    }
}
