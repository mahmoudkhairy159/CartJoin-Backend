<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Illuminate\Support\Collection as SupportCollection;
use Modules\Subscription\App\Models\SubscriptionInvoice;
use Modules\Subscription\App\Models\SubscriptionPlan;
use Modules\Subscription\App\Models\TenantSubscription;
use Modules\TenantAdmin\App\Models\TenantAdmin;

interface SubscriptionBillingRepositoryInterface
{
    public function plan(int $id, bool $lock = false): SubscriptionPlan;

    public function subscription(int $tenantId, bool $lock = false): ?TenantSubscription;

    public function lockTenant(int $tenantId): void;

    public function invoice(int $tenantId, int $id, bool $lock = false): SubscriptionInvoice;

    public function audit(int $tenantId, string $action, array $data): void;

    public function resourceUsage(int $tenantId, string $resource, bool $lock = false): int;

    public function hasUnresolvedProviderSession(int $tenantId, int $invoiceId): bool;

    public function hasSuccessfulPayment(int $tenantId, int $invoiceId): bool;

    public function tenantActive(int $tenantId): bool;

    public function publishedCapacity(): array;

    public function publishedCapacityById(array $ids): SupportCollection;

    public function lockCapacityVersions(string $slug): int;

    public function insertCapacityVersion(array $data): int;

    public function workspaceCode(int $tenantId): ?string;

    public function billingPayer(int $tenantId, int $actorId): ?TenantAdmin;

    public function saveTerms(TenantSubscription $subscription, array $changes): void;

    public function saveInvoiceStatus(SubscriptionInvoice $invoice, array $changes): void;
}
