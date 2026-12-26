<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;
use Modules\Tenant\App\Contracts\CommercePolicyRepositoryInterface;
use Modules\Tenant\App\Enums\CommerceMode;

final readonly class CommercePolicy implements CommercePolicyInterface
{
    public function __construct(private CommercePolicyRepositoryInterface $repository) {}

    public function mode(int $tenantId): CommerceMode
    {
        return $this->repository->marketplaceEnabled($tenantId) ? CommerceMode::MARKETPLACE : CommerceMode::STORE;
    }

    public function lockMode(int $tenantId): CommerceMode
    {
        $this->repository->lockTenant($tenantId);

        return $this->mode($tenantId);
    }

    public function canSellVendor(int $tenantId, int $vendorId): bool
    {
        return $this->mode($tenantId) === CommerceMode::MARKETPLACE && $this->repository->vendorApproved($tenantId, $vendorId)
            && (! app()->bound(EntitlementServiceInterface::class) || (app(EntitlementServiceInterface::class)->marketplaceAllowed($tenantId) && app(EntitlementServiceInterface::class)->canStartSales($tenantId)));
    }

    public function storefrontOpen(int $tenantId): bool
    {
        return $this->repository->storefrontOpen($tenantId);
    }

    public function assertModeChange(int $tenantId, bool $marketplace): void
    {
        $this->repository->lockTenant($tenantId);
        if ($marketplace && app()->bound(EntitlementServiceInterface::class) && ! app(EntitlementServiceInterface::class)->marketplaceAllowed($tenantId)) {
            throw ValidationException::withMessages(['vendor_marketplace_enabled' => __('tenant::app.commerce.marketplace-required')]);
        }
        if (! $marketplace && $this->mode($tenantId) === CommerceMode::MARKETPLACE) {
            $blockers = $this->downgradeBlockers($tenantId);
            if ($blockers !== []) {
                throw ValidationException::withMessages([
                    'vendor_marketplace_enabled' => __('tenant::app.commerce.downgrade-blocked').': '.implode(', ', array_keys($blockers)),
                ]);
            }
        }
    }

    public function downgradeBlockers(int $tenantId): array
    {
        return $this->repository->downgradeBlockers($tenantId);
    }

    public function scopePublicOffers(Builder $query): Builder
    {
        $query = $this->repository->scopePublicOffers($query);

        return app()->bound(EntitlementServiceInterface::class) ? app(EntitlementServiceInterface::class)->scopeVendorOffers($query) : $query;
    }
}
