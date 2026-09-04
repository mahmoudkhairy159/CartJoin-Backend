<?php

declare(strict_types=1);

namespace Modules\Vendor\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Models\VendorPayoutAccount;

/**
 * Seeds at least one payout account per vendor via Vendor::vendorPayoutAccounts().
 *
 * Payload shape matches StoreVendorPayoutAccountRequest (Admin):
 * vendor_id, tenant_id, provider, external_account_reference, is_verified.
 *
 * Unique on (vendor_id, tenant_id). Prefers an approved tenant_vendors link when
 * present; otherwise cycles seeded tenants so every vendor still gets a row.
 */
class VendorPayoutAccountSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $vendors = Vendor::withoutGlobalScopes()->orderBy('id')->get();

        if ($vendors->isEmpty()) {
            $this->command->warn('No vendors found. Please run VendorSeeder first.');
            $this->seedStatistics('VendorPayoutAccountSeeder', [
                'Status' => 'skipped — no vendors',
            ]);

            return;
        }

        $tenantIds = Tenant::query()->orderBy('id')->pluck('id')->values();

        if ($tenantIds->isEmpty()) {
            $this->command->warn('No tenants found. Please run TenantSeeder before payout accounts.');
            $this->seedStatistics('VendorPayoutAccountSeeder', [
                'Status' => 'skipped — no tenants',
            ]);

            return;
        }

        $providers = $this->egyptianProviders();
        $created = 0;
        $existing = 0;
        $skipped = 0;

        foreach ($vendors->values() as $index => $vendor) {
            $tenantId = $this->resolveTenantIdForVendor((int) $vendor->id, $tenantIds, $index);

            if ($tenantId === null) {
                $this->command->warn("Could not resolve tenant for vendor {$vendor->id}. Skipping payout account.");
                $skipped++;

                continue;
            }

            $provider = $providers[$index % count($providers)];
            $reference = $this->buildExternalReference($provider['code'], (int) $vendor->id, $tenantId);

            /** @var VendorPayoutAccount $account */
            $account = $vendor->vendorPayoutAccounts()->firstOrCreate(
                [
                    'vendor_id' => $vendor->id,
                    'tenant_id' => $tenantId,
                ],
                [
                    'provider' => $provider['code'],
                    'external_account_reference' => $reference,
                    'is_verified' => $index % 3 === 0 ? 1 : 0,
                ]
            );

            if ($account->wasRecentlyCreated) {
                $created++;
            } else {
                $existing++;
            }
        }

        $this->seedStatistics('VendorPayoutAccountSeeder', [
            'Vendors covered' => $vendors->count(),
            'Accounts created this run' => $created,
            'Accounts already present' => $existing,
            'Skipped' => $skipped,
            'Rows in vendor_payout_accounts' => VendorPayoutAccount::query()->count(),
        ]);
    }

    /**
     * @param  Collection<int, int|string>  $tenantIds
     */
    private function resolveTenantIdForVendor(int $vendorId, $tenantIds, int $index): ?int
    {
        $linkedTenantId = TenantVendor::query()
            ->where('vendor_id', $vendorId)
            ->orderBy('id')
            ->value('tenant_id');

        if ($linkedTenantId !== null) {
            return (int) $linkedTenantId;
        }

        if ($tenantIds->isEmpty()) {
            return null;
        }

        return (int) $tenantIds[$index % $tenantIds->count()];
    }

    /**
     * Realistic Egypt / MENA payout rails used as free-form provider strings.
     *
     * @return list<array{code: string, label: string}>
     */
    private function egyptianProviders(): array
    {
        return [
            ['code' => 'fawry', 'label' => 'Fawry'],
            ['code' => 'paymob', 'label' => 'Paymob'],
            ['code' => 'instapay', 'label' => 'InstaPay'],
            ['code' => 'bank_transfer_cib', 'label' => 'CIB Bank Transfer'],
            ['code' => 'bank_transfer_nbe', 'label' => 'NBE Bank Transfer'],
            ['code' => 'bank_transfer_banque_misr', 'label' => 'Banque Misr Transfer'],
            ['code' => 'vodafone_cash', 'label' => 'Vodafone Cash'],
            ['code' => 'orange_cash', 'label' => 'Orange Cash'],
            ['code' => 'etisalat_cash', 'label' => 'Etisalat Cash'],
            ['code' => 'valu', 'label' => 'valU'],
        ];
    }

    private function buildExternalReference(string $provider, int $vendorId, int $tenantId): string
    {
        return match ($provider) {
            'fawry' => sprintf('FWRY-EG-%04d-%04d', $vendorId, $tenantId),
            'paymob' => sprintf('PMB-EG-%04d-%04d', $vendorId, $tenantId),
            'instapay' => sprintf('IPAY-EG-%04d-%04d', $vendorId, $tenantId),
            'bank_transfer_cib' => sprintf('EG%022d', 100000000000000000 + ($vendorId * 1000) + $tenantId),
            'bank_transfer_nbe' => sprintf('EG%022d', 200000000000000000 + ($vendorId * 1000) + $tenantId),
            'bank_transfer_banque_misr' => sprintf('EG%022d', 300000000000000000 + ($vendorId * 1000) + $tenantId),
            'vodafone_cash' => sprintf('+2010%08d', 20000000 + $vendorId),
            'orange_cash' => sprintf('+2012%08d', 20000000 + $vendorId),
            'etisalat_cash' => sprintf('+2011%08d', 20000000 + $vendorId),
            'valu' => sprintf('VALU-EG-%04d-%04d', $vendorId, $tenantId),
            default => sprintf('EG-PAYOUT-%04d-%04d', $vendorId, $tenantId),
        };
    }
}
