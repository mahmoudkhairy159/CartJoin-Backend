<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Subscription\App\Models\SubscriptionChangeRequest;
use Modules\Subscription\App\Models\SubscriptionInvoice;
use Modules\Subscription\App\Models\SubscriptionPaymentEvent;
use Modules\Subscription\App\Models\SubscriptionPlan;
use Modules\Subscription\App\Models\SubscriptionQuote;
use Modules\Subscription\App\Models\TenantSubscription;

interface SubscriptionRepositoryInterface
{
    public function plans(bool $public = false, array $filters = []): Collection;

    public function planPage(bool $acquirable, array $filters, int $page, int $perPage): LengthAwarePaginator;

    public function publicPlanCatalog(array $filters, int $page, int $perPage): LengthAwarePaginator;

    public function publicPlanFamilies(array $filters, int $page, int $perPage): LengthAwarePaginator;

    public function plan(int $id, bool $lock = false): SubscriptionPlan;

    public function planForAcquisition(int $id): SubscriptionPlan;

    public function createPlan(array $data): array;

    public function editDraft(int $id, array $data): SubscriptionPlan;

    public function publishDraft(int $id, int $revision, callable $validate): array;

    public function subscription(int $tenantId, bool $lock = false): ?TenantSubscription;

    public function lockTenant(int $tenantId): void;

    public function createSubscription(array $data): TenantSubscription;

    public function invoices(int $tenantId, int $perPage = 20): LengthAwarePaginator;

    public function invoice(int $tenantId, int $id, bool $lock = false): SubscriptionInvoice;

    public function invoiceByKey(int $tenantId, string $key): ?SubscriptionInvoice;

    public function createInvoice(array $data): SubscriptionInvoice;

    public function event(string $provider, string $id): ?SubscriptionPaymentEvent;

    public function createEvent(array $data): SubscriptionPaymentEvent;

    public function audit(int $tenantId, string $action, array $data): void;

    public function usage(int $tenantId, bool $lock = false): array;

    public function resourceUsage(int $tenantId, string $resource, bool $lock = false): int;

    public function orderUsage(int $tenantId, ?string $periodStart, bool $lock = false): int;

    public function subscriptionsDue(int $afterTenantId, int $limit): array;

    public function saveQuote(array $data): SubscriptionQuote;

    public function quote(int $tenantId, string $reference): SubscriptionQuote;

    public function changeRequest(int $tenantId, string $key): ?SubscriptionChangeRequest;

    public function quoteConsumed(int $quoteId): bool;

    public function saveChangeRequest(array $data): void;

    public function openInvoices(int $tenantId, bool $lock = false): Collection;

    public function hasUnresolvedProviderSession(int $tenantId, int $invoiceId): bool;

    public function hasSuccessfulPayment(int $tenantId, int $invoiceId): bool;

    public function tenantActive(int $tenantId): bool;

    public function scopeVendorOffers(Builder $query): Builder;

    public function tenantExists(int $tenantId): bool;

    public function retirePlan(SubscriptionPlan $plan): void;

    public function saveTerms(TenantSubscription $subscription, array $changes): void;

    public function saveInvoiceStatus(SubscriptionInvoice $invoice, array $changes): void;

    public function refreshedTerms(TenantSubscription $subscription): TenantSubscription;
}
