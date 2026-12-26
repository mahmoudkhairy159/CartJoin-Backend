<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionRepositoryInterface;
use Modules\Subscription\App\Exceptions\SubscriptionRuleViolation;
use Modules\Subscription\App\Models\TenantSubscription;
use Modules\Subscription\App\Support\PackageFeatureCatalog;
use Modules\Subscription\App\Support\SubscriptionAccess;

final readonly class EntitlementService implements EntitlementServiceInterface
{
    public function __construct(private SubscriptionRepositoryInterface $repository) {}

    public function scopeVendorOffers(Builder $query): Builder
    {
        return $this->repository->scopeVendorOffers($query);
    }

    public function canStartSales(int $tenantId): bool
    {
        return $this->serviceState($tenantId)['new_sales_allowed'];
    }

    public function canPlaceOrder(int $tenantId): bool
    {
        $subscription = $this->repository->subscription($tenantId);
        if (! SubscriptionAccess::describe($subscription, $this->repository->tenantActive($tenantId), now())['new_sales_allowed']) {
            return false;
        }

        $limit = $subscription?->plan->max_orders;

        return $limit === null || $this->repository->orderUsage($tenantId, $subscription->getRawOriginal('period_starts_at')) < $limit;
    }

    public function marketplaceAllowed(int $tenantId): bool
    {
        return $this->planAllowsMarketplace($this->repository->subscription($tenantId));
    }

    public function packageFeatureAccess(int $tenantId): array
    {
        $subscription = $this->repository->subscription($tenantId);
        $service = SubscriptionAccess::describe($subscription, $this->repository->tenantActive($tenantId), now());

        return [
            'keys' => $subscription?->plan->effectiveFeatureKeys() ?? PackageFeatureCatalog::legacyKeys(true),
            'service_available' => $service['new_sales_allowed'],
            'service_state' => $service['state'],
            'marketplace_allowed' => $this->planAllowsMarketplace($subscription),
        ];
    }

    public function serviceState(int $tenantId): array
    {
        return SubscriptionAccess::describe($this->repository->subscription($tenantId), $this->repository->tenantActive($tenantId), now());
    }

    public function quotaUsage(int $tenantId): array
    {
        $subscription = $this->repository->subscription($tenantId);
        $plan = $subscription?->plan;
        $quotas = [];
        $usage = $this->repository->usage($tenantId) + [
            'orders' => $this->repository->orderUsage($tenantId, $subscription?->getRawOriginal('period_starts_at')),
        ];
        foreach ($usage as $resource => $used) {
            $value = SubscriptionCapacityPacks::limit($plan, $resource, $subscription?->capacity_packs ?? []);
            $limit = $value === null ? null : (int) $value;
            $quotas[$resource] = ['used' => $used, 'limit' => $limit, 'remaining' => $limit === null ? null : max(0, $limit - $used)];
        }

        return $quotas;
    }

    public function orderPeriodForPlacement(int $tenantId, int $orderCount): ?string
    {
        if ($orderCount < 1 || DB::transactionLevel() < 1) {
            throw new \LogicException('Order quota requires a positive order count in the placement transaction.');
        }

        $this->repository->lockTenant($tenantId);
        $subscription = $this->repository->subscription($tenantId, true);
        $service = SubscriptionAccess::describe($subscription, $this->repository->tenantActive($tenantId), now());
        if (! $service['new_sales_allowed']) {
            throw new SubscriptionRuleViolation('service_restricted', 'subscription', __('subscription::app.checkout-unavailable'));
        }

        // Grace keeps the same billing-period key until renewal is applied.
        $period = $subscription?->getRawOriginal('period_starts_at');
        $limit = $subscription?->plan->max_orders;
        if ($limit !== null && $this->repository->orderUsage($tenantId, $period, true) + $orderCount > $limit) {
            throw new SubscriptionRuleViolation('order_quota_reached', 'max_orders', __('subscription::app.checkout-unavailable'));
        }

        return $period;
    }

    private function planAllowsMarketplace(?TenantSubscription $subscription): bool
    {
        return $subscription === null || ($subscription->plan->marketplace_enabled && ($subscription->pendingPlan?->marketplace_enabled ?? true));
    }

    public function assertCapacity(int $tenantId, string $resource, int $additional = 1): void
    {
        if (! in_array($resource, ['products', 'vendors', 'staff', 'branches'], true) || $additional < 0) {
            throw new \InvalidArgumentException('Unknown quota.');
        }
        if ($additional === 0) {
            return;
        }
        DB::transaction(function () use ($tenantId, $resource, $additional): void {
            $this->repository->lockTenant($tenantId);
            $subscription = $this->repository->subscription($tenantId, true);
            $service = SubscriptionAccess::describe($subscription, $this->repository->tenantActive($tenantId), now());
            if (! $service['new_sales_allowed']) {
                throw new SubscriptionRuleViolation('service_restricted', 'subscription', __('subscription::app.sales-restricted'));
            }
            // Legacy writes share the enrollment lock even though they have no plan limit yet.
            if ($subscription === null) {
                return;
            }
            if ($resource === 'vendors' && ! $this->planAllowsMarketplace($subscription)) {
                throw new SubscriptionRuleViolation('marketplace_required', 'subscription', __('tenant::app.commerce.marketplace-required'));
            }
            $limit = SubscriptionCapacityPacks::limit($subscription->plan, $resource, $subscription->capacity_packs ?? []);
            if ($limit !== null && $this->repository->resourceUsage($tenantId, $resource, true) + $additional > (int) $limit) {
                throw new SubscriptionRuleViolation('capacity_exceeded', 'max_'.$resource, __('subscription::app.quota-exceeded', ['resource' => $resource, 'limit' => $limit]));
            }
        }, 3);
    }
}
