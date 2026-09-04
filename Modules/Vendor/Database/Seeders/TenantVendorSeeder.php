<?php

declare(strict_types=1);

namespace Modules\Vendor\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Data\EgyptEcommerceCorporates;
use Modules\Tenant\App\Enums\TenantTypeEnum;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorActorType;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;

/**
 * Seeds tenant↔vendor marketplace associations via TenantVendor::updateOrCreate().
 *
 * Payload shape matches StoreTenantVendorRequest: tenant_id, vendor_id,
 * commission_percentage, notes — plus lifecycle fields (status, approval
 * timestamps) so vendor payout accounts and vendor-api workspaces resolve.
 *
 * Requires TenantSeeder and VendorSeeder to have run first.
 */
class TenantVendorSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /** Major Egypt marketplace tenants that onboard third-party vendors. */
    private const MARKETPLACE_CODES = ['TEN004', 'TEN005', 'TEN006'];

    public function run(): void
    {
        /** @var Collection<string, Tenant> $tenantsByCode */
        $tenantsByCode = Tenant::query()->get()->keyBy('code');

        $vendorsBySlug = Vendor::withoutGlobalScopes()->get()->keyBy('slug');
        $vendorsByEmail = Vendor::withoutGlobalScopes()->get()->keyBy('email');

        if ($tenantsByCode->isEmpty()) {
            $this->command->warn('No tenants found. Please run TenantSeeder first.');
            $this->seedStatistics('TenantVendorSeeder', [
                'Status' => 'skipped — no tenants',
            ]);

            return;
        }

        if ($vendorsBySlug->isEmpty()) {
            $this->command->warn('No vendors found. Please run VendorSeeder first.');
            $this->seedStatistics('TenantVendorSeeder', [
                'Status' => 'skipped — no vendors',
            ]);

            return;
        }

        $definitions = array_merge(
            $this->legacyAssociations($tenantsByCode, $vendorsBySlug),
            $this->egyptEcommerceAssociations($tenantsByCode, $vendorsByEmail),
        );

        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($definitions as $definition) {
            $tenantId = $definition['tenant_id'] ?? null;
            $vendorId = $definition['vendor_id'] ?? null;

            if ($tenantId === null || $vendorId === null) {
                $skipped++;

                continue;
            }

            $association = TenantVendor::query()->updateOrCreate(
                [
                    'tenant_id' => $tenantId,
                    'vendor_id' => $vendorId,
                ],
                $this->buildAssociationAttributes($definition)
            );

            if ($association->wasRecentlyCreated) {
                $created++;
            } else {
                $updated++;
            }
        }

        $this->seedStatistics('TenantVendorSeeder', [
            'Associations defined' => count($definitions),
            'Created this run' => $created,
            'Updated this run' => $updated,
            'Skipped (missing tenant/vendor)' => $skipped,
            'Rows in tenant_vendors' => TenantVendor::query()->count(),
            'Approved links' => TenantVendor::query()->where('status', TenantVendorStatus::APPROVED->value)->count(),
            'Pending links' => TenantVendor::query()->where('status', TenantVendorStatus::PENDING->value)->count(),
            'Suspended links' => TenantVendor::query()->where('status', TenantVendorStatus::SUSPENDED->value)->count(),
            'Rejected links' => TenantVendor::query()->where('status', TenantVendorStatus::REJECTED->value)->count(),
        ]);
    }

    /**
     * @param  Collection<string, Tenant>  $tenantsByCode
     * @param  Collection<string, Vendor>  $vendorsBySlug
     * @return list<array<string, mixed>>
     */
    private function legacyAssociations(Collection $tenantsByCode, Collection $vendorsBySlug): array
    {
        $nileSupplies = $vendorsBySlug->get('nile-supplies');
        $cairoBrands = $vendorsBySlug->get('cairo-brands');

        $northstar = $tenantsByCode->get('TEN001');
        $riverlane = $tenantsByCode->get('TEN002');
        $palm = $tenantsByCode->get('TEN003');

        $definitions = [];

        if ($northstar && $nileSupplies) {
            $definitions[] = [
                'tenant_id' => $northstar->id,
                'vendor_id' => $nileSupplies->id,
                'status' => TenantVendorStatus::APPROVED,
                'commission_percentage' => '12.00',
                'notes' => 'Launch partner — general merchandise catalog approved for Northstar Marketplace.',
                'is_home' => true,
            ];
        }

        if ($northstar && $cairoBrands) {
            $definitions[] = [
                'tenant_id' => $northstar->id,
                'vendor_id' => $cairoBrands->id,
                'status' => TenantVendorStatus::PENDING,
                'commission_percentage' => '10.50',
                'notes' => 'Awaiting signed marketplace agreement and tax registration upload.',
                'is_home' => false,
            ];
        }

        if ($riverlane && $nileSupplies) {
            $definitions[] = [
                'tenant_id' => $riverlane->id,
                'vendor_id' => $nileSupplies->id,
                'status' => TenantVendorStatus::APPROVED,
                'commission_percentage' => '10.50',
                'notes' => 'Approved for Riverlane Retail — standard fulfillment SLA.',
                'is_home' => false,
            ];
        }

        if ($riverlane && $cairoBrands) {
            $definitions[] = [
                'tenant_id' => $riverlane->id,
                'vendor_id' => $cairoBrands->id,
                'status' => TenantVendorStatus::APPROVED,
                'commission_percentage' => '11.00',
                'notes' => 'Branded goods distributor onboarded after KYB review.',
                'is_home' => true,
            ];
        }

        if ($palm && $cairoBrands) {
            $definitions[] = [
                'tenant_id' => $palm->id,
                'vendor_id' => $cairoBrands->id,
                'status' => TenantVendorStatus::APPROVED,
                'commission_percentage' => '9.00',
                'notes' => 'Approved for Palm Basket grocery-adjacent assortment.',
                'is_home' => false,
            ];
        }

        if ($palm && $nileSupplies) {
            $definitions[] = [
                'tenant_id' => $palm->id,
                'vendor_id' => $nileSupplies->id,
                'status' => TenantVendorStatus::REJECTED,
                'commission_percentage' => '8.00',
                'notes' => 'Rejected — assortment overlap with existing private-label SKUs.',
                'is_home' => false,
            ];
        }

        return $definitions;
    }

    /**
     * @param  Collection<string, Tenant>  $tenantsByCode
     * @param  Collection<string, Vendor>  $vendorsByEmail
     * @return list<array<string, mixed>>
     */
    private function egyptEcommerceAssociations(Collection $tenantsByCode, Collection $vendorsByEmail): array
    {
        $definitions = [];

        foreach (EgyptEcommerceCorporates::all() as $index => $corp) {
            $tenant = $tenantsByCode->get($corp['code']);
            $vendor = $vendorsByEmail->get('vendor@'.$corp['domain']);

            if (! $tenant || ! $vendor) {
                continue;
            }

            $definitions[] = [
                'tenant_id' => $tenant->id,
                'vendor_id' => $vendor->id,
                'status' => TenantVendorStatus::APPROVED,
                'commission_percentage' => $this->commissionForType($corp['type'], $index),
                'notes' => $this->homeMarketplaceNote($corp['name_en']),
                'is_home' => true,
            ];

            foreach (self::MARKETPLACE_CODES as $marketplaceCode) {
                if ($marketplaceCode === $corp['code']) {
                    continue;
                }

                if (! $this->shouldCrossListOnMarketplace($index, $marketplaceCode)) {
                    continue;
                }

                $marketplaceTenant = $tenantsByCode->get($marketplaceCode);

                if (! $marketplaceTenant) {
                    continue;
                }

                $definitions[] = [
                    'tenant_id' => $marketplaceTenant->id,
                    'vendor_id' => $vendor->id,
                    'status' => $this->resolveCrossMarketplaceStatus((int) $marketplaceTenant->id, (int) $vendor->id),
                    'commission_percentage' => $this->marketplaceCommission($marketplaceCode, $corp['type'], $index),
                    'notes' => $this->crossMarketplaceNote($corp['name_en'], $marketplaceCode),
                    'is_home' => false,
                ];
            }
        }

        return $definitions;
    }

    private function shouldCrossListOnMarketplace(int $vendorIndex, string $marketplaceCode): bool
    {
        $marketplaceIndex = (int) substr($marketplaceCode, 3);

        return match ($marketplaceCode) {
            'TEN004' => $vendorIndex % 2 === 0,
            'TEN005' => ($vendorIndex + $marketplaceIndex) % 3 === 0,
            'TEN006' => ($vendorIndex + 1) % 5 === 0,
            default => false,
        };
    }

    private function resolveCrossMarketplaceStatus(int $tenantId, int $vendorId): TenantVendorStatus
    {
        $bucket = ($tenantId * 31 + $vendorId) % 100;

        return match (true) {
            $bucket < 85 => TenantVendorStatus::APPROVED,
            $bucket < 93 => TenantVendorStatus::PENDING,
            $bucket < 98 => TenantVendorStatus::SUSPENDED,
            default => TenantVendorStatus::REJECTED,
        };
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    private function buildAssociationAttributes(array $definition): array
    {
        /** @var TenantVendorStatus $status */
        $status = $definition['status'];
        $isHome = (bool) ($definition['is_home'] ?? false);
        $approvedAt = $this->approvalTimestamp($status, (int) $definition['tenant_id'], (int) $definition['vendor_id'], $isHome);

        $attributes = [
            'status' => $status->value,
            'commission_percentage' => $definition['commission_percentage'] ?? '0.00',
            'notes' => $definition['notes'] ?? null,
            'approved_by_id' => null,
            'approved_by_type' => null,
            'approved_at' => $approvedAt,
            'first_approved_by_id' => null,
            'first_approved_by_type' => null,
            'first_approved_at' => null,
        ];

        if ($status === TenantVendorStatus::APPROVED) {
            $attributes['approved_by_type'] = TenantVendorActorType::SYSTEM->value;
            $attributes['first_approved_by_type'] = TenantVendorActorType::SYSTEM->value;
            $attributes['first_approved_at'] = $approvedAt;
        }

        if ($status === TenantVendorStatus::SUSPENDED) {
            $attributes['approved_by_type'] = TenantVendorActorType::SYSTEM->value;
            $attributes['approved_at'] = $approvedAt?->copy()->subDays(30);
        }

        return $attributes;
    }

    private function approvalTimestamp(
        TenantVendorStatus $status,
        int $tenantId,
        int $vendorId,
        bool $isHome
    ): ?Carbon {
        if (! in_array($status, [TenantVendorStatus::APPROVED, TenantVendorStatus::SUSPENDED], true)) {
            return null;
        }

        $daysAgo = (($tenantId + $vendorId) % 180) + ($isHome ? 30 : 7);

        return Carbon::now('UTC')->subDays($daysAgo);
    }

    private function commissionForType(TenantTypeEnum $type, int $seed): string
    {
        $value = match ($type) {
            TenantTypeEnum::WHOLESALER => 3 + ($seed % 4),
            TenantTypeEnum::MANUFACTURER => 5 + ($seed % 6),
            TenantTypeEnum::RETAILER => 8 + ($seed % 8),
            TenantTypeEnum::FRANCHISE => 10 + ($seed % 5),
            TenantTypeEnum::SERVICE_PROVIDER => 12 + ($seed % 9),
            TenantTypeEnum::DROPSHIPPER => 11 + ($seed % 8),
        };

        return sprintf('%.2f', (float) $value);
    }

    private function marketplaceCommission(string $marketplaceCode, TenantTypeEnum $type, int $seed): string
    {
        $base = (float) $this->commissionForType($type, $seed);

        $adjustment = match ($marketplaceCode) {
            'TEN004' => 1.50,
            'TEN005' => 1.00,
            'TEN006' => 0.75,
            default => 0.00,
        };

        return sprintf('%.2f', min(20.0, $base + $adjustment));
    }

    private function homeMarketplaceNote(string $brandName): string
    {
        return sprintf(
            '%s onboarded on its primary marketplace tenant after KYB and catalog review.',
            $brandName
        );
    }

    private function crossMarketplaceNote(string $brandName, string $marketplaceCode): string
    {
        $marketplace = match ($marketplaceCode) {
            'TEN004' => 'Amazon Egypt',
            'TEN005' => 'Noon Egypt',
            'TEN006' => 'Jumia Egypt',
            default => 'marketplace tenant',
        };

        return sprintf('%s listed on %s — standard third-party seller contract.', $brandName, $marketplace);
    }
}
