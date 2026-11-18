<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Subscription\App\Enums\SubscriptionStatus;
use Modules\Subscription\App\Models\TenantSubscription;
use Modules\Subscription\App\Repositories\SubscriptionRepository;
use Modules\Subscription\App\Support\PackageFeatureCatalog;

final readonly class EntitlementService implements EntitlementServiceInterface
{
    public function __construct(private SubscriptionRepository $repository) {}

    public function scopeVendorOffers(Builder $query): Builder
    {
        return $this->repository->scopeVendorOffers($query);
    }

    public function canStartSales(int $tenantId): bool
    {
        if (! $this->repository->tenantActive($tenantId)) {
            return false;
        }

        return $this->serviceAvailable($this->repository->subscription($tenantId));
    }

    public function marketplaceAllowed(int $tenantId): bool
    {
        return $this->planAllowsMarketplace($this->repository->subscription($tenantId));
    }

    public function packageFeatureAccess(int $tenantId): array
    {
        $subscription = $this->repository->subscription($tenantId);

        return [
            'keys' => $subscription?->plan->effectiveFeatureKeys() ?? PackageFeatureCatalog::legacyKeys(true),
            'service_available' => $this->repository->tenantActive($tenantId) && $this->serviceAvailable($subscription),
            'marketplace_allowed' => $this->planAllowsMarketplace($subscription),
        ];
    }

    private function serviceAvailable(?TenantSubscription $subscription): bool
    {
        // Existing merchants retain legacy access until explicitly enrolled.
        if ($subscription === null) {
            return true;
        }

        return match ($subscription->status) {
            SubscriptionStatus::TRIALING, SubscriptionStatus::ACTIVE => $subscription->period_ends_at->isFuture(),
            SubscriptionStatus::PAST_DUE => $subscription->grace_ends_at?->isFuture() ?? false,
            default => false,
        };
    }

    private function planAllowsMarketplace(?TenantSubscription $subscription): bool
    {
        return $subscription === null || ($subscription->plan->marketplace_enabled && ($subscription->pendingPlan?->marketplace_enabled ?? true));
    }

    public function assertCapacity(int $tenantId, string $resource, int $additional = 1): void
    {
        if (! in_array($resource, ['products', 'vendors', 'staff'], true) || $additional < 0) {
            throw new \InvalidArgumentException('Unknown quota.');
        }
        // Grandfathered merchants have no plan quotas until explicit enrollment.
        if ($this->repository->subscription($tenantId) === null) {
            return;
        }
        DB::transaction(function () use ($tenantId, $resource, $additional): void {
            $this->repository->lockTenant($tenantId);
            if (! $this->canStartSales($tenantId)) {
                throw ValidationException::withMessages(['subscription' => __('subscription::app.sales-restricted')]);
            }
            $subscription = $this->repository->subscription($tenantId);
            if ($subscription === null) {
                return;
            }
            if ($resource === 'vendors' && ! $this->marketplaceAllowed($tenantId)) {
                throw ValidationException::withMessages(['subscription' => __('tenant::app.commerce.marketplace-required')]);
            }
            $limit = $subscription->plan->getAttribute('max_'.$resource);
            if ($limit !== null && $this->repository->usage($tenantId)[$resource] + $additional > (int) $limit) {
                throw ValidationException::withMessages(['max_'.$resource => __('subscription::app.quota-exceeded', ['resource' => $resource, 'limit' => $limit])]);
            }
        });
    }
}
