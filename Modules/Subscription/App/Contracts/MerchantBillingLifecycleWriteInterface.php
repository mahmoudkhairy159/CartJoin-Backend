<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\Subscription\App\Models\SubscriptionInvoice;
use Modules\Subscription\App\Models\TenantSubscription;

interface MerchantBillingLifecycleWriteInterface
{
    public function captureScopeDeletion(int $tenantId): ?array;

    public function recordScopeDeletion(int $tenantId, array $capture, CarbonImmutable $observedAt): void;

    public function enrolled(TenantSubscription $subscription): void;

    public function invoiceIssued(TenantSubscription $subscription, SubscriptionInvoice $invoice): void;

    public function paymentObserved(TenantSubscription $subscription, SubscriptionInvoice $invoice, bool $captured, bool $test, string $eventKey): void;

    public function termApplied(TenantSubscription $subscription, SubscriptionInvoice $invoice, bool $restored): void;

    public function provisioningBlocked(TenantSubscription $subscription, SubscriptionInvoice $invoice): void;

    public function cancellationIntent(TenantSubscription $subscription, bool $cancel): void;

    public function invoiceVoided(TenantSubscription $subscription, SubscriptionInvoice $invoice): void;
}
