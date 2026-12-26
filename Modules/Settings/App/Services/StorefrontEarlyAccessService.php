<?php

declare(strict_types=1);

namespace Modules\Settings\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Facades\DB;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Settings\App\Contracts\FeatureReleaseServiceInterface;
use Modules\Settings\App\Contracts\StorefrontEarlyAccessInterface;
use Modules\Settings\App\Contracts\StorefrontEarlyAccessRepositoryInterface;
use Modules\Settings\App\Exceptions\FeatureUnavailableException;
use Modules\Subscription\App\Support\PackageFeatureCatalog;
use Throwable;

final readonly class StorefrontEarlyAccessService implements StorefrontEarlyAccessInterface
{
    public const CATALOG_QUICK_FILTERS = 'storefront.catalog-quick-filters';

    public function __construct(
        private StorefrontEarlyAccessRepositoryInterface $choices,
        private FeatureReleaseServiceInterface $releases,
        private FeaturePolicyServiceInterface $policies,
        private AuditLogServiceInterface $audit,
        private TenantContextInterface $context,
    ) {}

    public function available(int $tenantId): bool
    {
        if (($this->context->id() ?? $tenantId) !== $tenantId) {
            return false;
        }

        try {
            return ($this->choices->findChoice($tenantId, self::CATALOG_QUICK_FILTERS)?->opted_in ?? false)
                && $this->offered($tenantId);
        } catch (Throwable $error) {
            report($error);

            return false;
        }
    }

    public function detail(int $tenantId): array
    {
        abort_unless($this->context->id() === $tenantId, 404);
        $offered = $this->offered($tenantId);
        $optedIn = $this->choices->findChoice($tenantId, self::CATALOG_QUICK_FILTERS)?->opted_in ?? false;

        return ['key' => self::CATALOG_QUICK_FILTERS, 'offered' => $offered, 'opted_in' => $optedIn];
    }

    public function update(int $tenantId, bool $optedIn): array
    {
        abort_unless($this->context->id() === $tenantId, 404);

        DB::transaction(function () use ($tenantId, $optedIn): void {
            $this->choices->lockTenant($tenantId);
            $before = $this->choices->findChoice($tenantId, self::CATALOG_QUICK_FILTERS)?->opted_in ?? false;
            if ($before === $optedIn) {
                return;
            }

            abort_if($optedIn && ! $this->offered($tenantId), 409);
            $choice = $this->choices->saveChoice($tenantId, self::CATALOG_QUICK_FILTERS, $optedIn);
            $this->audit->recordTransactional($tenantId, 'settings.early-access.changed', $choice, [
                'feature_key' => self::CATALOG_QUICK_FILTERS,
                'old' => $before,
                'new' => $optedIn,
            ], auth('tenant-api')->user());
        }, 3);

        return $this->detail($tenantId);
    }

    public function offered(int $tenantId): bool
    {
        if (($this->context->id() ?? $tenantId) !== $tenantId) {
            return false;
        }

        try {
            $this->policies->assertAvailable($tenantId, PackageFeatureCatalog::STOREFRONT_QUICK_FILTERS);
        } catch (FeatureUnavailableException) {
            return false;
        }

        return $this->releases->allowsGate(self::CATALOG_QUICK_FILTERS, $tenantId);
    }
}
