<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\App\DTOs\RetainedEvidenceBatch;
use Modules\Subscription\App\Contracts\MerchantBillingLifecycleReadInterface;
use Modules\Subscription\App\Contracts\MerchantBillingLifecycleRepositoryInterface;
use Modules\Subscription\App\Contracts\MerchantBillingLifecycleWriteInterface;
use Modules\Subscription\App\Models\SubscriptionInvoice;
use Modules\Subscription\App\Models\TenantSubscription;

final readonly class MerchantBillingLifecycleService implements MerchantBillingLifecycleReadInterface, MerchantBillingLifecycleWriteInterface
{
    public function __construct(private MerchantBillingLifecycleRepositoryInterface $repository, private TenantContextInterface $context) {}

    private function scope(?int $tenantId): void
    {
        abort_unless(($tenantId === null && $this->context->id() === null)
            || ($tenantId !== null && $tenantId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId)), 404);
    }

    private function write(TenantSubscription $subscription, ?SubscriptionInvoice $invoice = null): void
    {
        $this->scope((int) $subscription->tenant_id);
        if (DB::transactionLevel() < 1 || ($invoice !== null && ((int) $invoice->tenant_id !== (int) $subscription->tenant_id || (int) $invoice->subscription_id !== (int) $subscription->id))) {
            throw new \LogicException('Billing observations belong to their scoped original producer transaction.');
        }
    }

    public function enrolled(TenantSubscription $subscription): void
    {
        $this->write($subscription);
        $this->repository->enrolled($subscription);
    }

    public function invoiceIssued(TenantSubscription $subscription, SubscriptionInvoice $invoice): void
    {
        $this->write($subscription, $invoice);
        $this->repository->invoiceIssued($subscription, $invoice);
    }

    public function paymentObserved(TenantSubscription $subscription, SubscriptionInvoice $invoice, bool $captured, bool $test, string $eventKey): void
    {
        $this->write($subscription, $invoice);
        $this->repository->paymentObserved($subscription, $invoice, $captured, $test, $eventKey);
    }

    public function termApplied(TenantSubscription $subscription, SubscriptionInvoice $invoice, bool $restored): void
    {
        $this->write($subscription, $invoice);
        $this->repository->termApplied($subscription, $invoice, $restored);
    }

    public function provisioningBlocked(TenantSubscription $subscription, SubscriptionInvoice $invoice): void
    {
        $this->write($subscription, $invoice);
        $this->repository->provisioningBlocked($subscription, $invoice);
    }

    public function cancellationIntent(TenantSubscription $subscription, bool $cancel): void
    {
        $this->write($subscription);
        $this->repository->cancellationIntent($subscription, $cancel);
    }

    public function invoiceVoided(TenantSubscription $subscription, SubscriptionInvoice $invoice): void
    {
        $this->write($subscription, $invoice);
        $this->repository->invoiceVoided($subscription, $invoice);
    }

    public function captureScopeDeletion(int $tenantId): ?array
    {
        $this->scope($tenantId);

        return $this->repository->captureScopeDeletion($tenantId);
    }

    public function recordScopeDeletion(int $tenantId, array $capture, CarbonImmutable $observedAt): void
    {
        $this->scope($tenantId);
        $this->repository->recordScopeDeletion($tenantId, $capture, $observedAt);
    }

    public function episodesBatch(?int $tenantId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId = 0, int $limit = 200): RetainedEvidenceBatch
    {
        $this->scope($tenantId);

        return $this->repository->episodesBatch($tenantId, $from, $toExclusive, $knowledgeAsOf, max(0, $afterId), min(200, max(1, $limit)));
    }

    public function eventsBatch(?int $tenantId, CarbonImmutable $from, CarbonImmutable $toExclusive, CarbonImmutable $knowledgeAsOf, int $afterId = 0, int $limit = 200): RetainedEvidenceBatch
    {
        $this->scope($tenantId);

        return $this->repository->eventsBatch($tenantId, $from, $toExclusive, $knowledgeAsOf, max(0, $afterId), min(200, max(1, $limit)));
    }
}
