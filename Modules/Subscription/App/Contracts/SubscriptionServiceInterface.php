<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Subscription\App\Models\SubscriptionInvoice;
use Modules\Subscription\App\Models\SubscriptionPlan;
use Modules\Subscription\App\Models\TenantSubscription;

interface SubscriptionServiceInterface
{
    public function plans(bool $public = false, array $filters = []);

    public function planPage(bool $acquirable, array $filters, int $page, int $perPage): LengthAwarePaginator;

    public function publicPlanCatalog(array $filters, int $page, int $perPage): LengthAwarePaginator;

    public function publicPlanFamilies(array $filters, int $page, int $perPage): LengthAwarePaginator;

    public function createPlan(array $data): SubscriptionPlan;

    public function planPreview(int $id): SubscriptionPlan;

    public function editDraft(int $id, array $data): SubscriptionPlan;

    public function publishDraft(int $id, int $revision): SubscriptionPlan;

    public function retirePlan(int $id): void;

    public function featureCatalog(): array;

    public function overview(int $tenantId, bool $includeFeatureAccess = false): array;

    public function enroll(int $tenantId, int $planId): TenantSubscription;

    public function quote(int $tenantId, int $planId): array;

    public function requestChange(int $tenantId, string $quoteReference, string $idempotencyKey): array;

    public function earlyRenewal(int $tenantId): SubscriptionInvoice;

    public function invoices(int $tenantId, int $perPage = 20);

    public function paymentReturn(int $tenantId, string $reference): SubscriptionInvoice;

    public function invoice(int $tenantId, int $invoiceId): SubscriptionInvoice;

    public function testPayment(int $tenantId, int $invoiceId, string $eventId, bool $succeeded): SubscriptionInvoice;

    public function canCollectInvoice(int $tenantId, SubscriptionInvoice $invoice): bool;

    public function recordVerifiedPaymobPayment(int $tenantId, int $invoiceId, string $eventId, string $currency, string $amount, bool $succeeded, bool $withinPaymentWindow = true, ?string $capturedAt = null): void;

    public function reconcilePaidInvoice(int $tenantId, int $invoiceId): TenantSubscription;

    public function voidInvoice(int $tenantId, int $invoiceId, string $reason): SubscriptionInvoice;

    public function cancelScheduledChange(int $tenantId): TenantSubscription;

    public function cancel(int $tenantId, bool $cancel): TenantSubscription;

    public function processCycle(int $tenantId): void;

    public function renewalNoticeStillApplies(TenantSubscription $subscription, string $action, ?int $planId, ?int $invoiceId): bool;

    public function dueTenantIds(int $afterTenantId = 0, int $limit = 200): array;
}
