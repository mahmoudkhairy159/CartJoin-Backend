<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Currency\App\Models\Currency;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * Backs spec US5 / acceptance scenario 9 — a vendor's tenant-A workspace
 * must not surface tenant-B statements/payouts, and a cross-vendor id must
 * 404. Wrong-scope returns 404, not 403.
 */
class VendorIsolationTest extends TestCase
{
    use RefreshDatabase;

    private SettlementPayoutServiceInterface $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = $this->app->make(SettlementPayoutServiceInterface::class);
    }

    public function test_cross_tenant_settlement_returns_null(): void
    {
        [$tenantA, $vendorA, $currencyA] = $this->seedRelationship();
        [$tenantB] = $this->seedRelationship();

        $statement = Settlement::factory()->create([
            'tenant_id' => $tenantA->id,
            'vendor_id' => $vendorA->id,
            'currency_id' => $currencyA->id,
            'status' => 'closed',
        ]);

        // Tenant B has an approved link with its own vendor; asking for A's
        // settlement under tenant B's scope must miss.
        $found = $this->service->findSettlementForVendor($tenantB->id, $vendorA->id, $statement->id);
        $this->assertNull($found);
    }

    public function test_cross_vendor_payout_returns_null(): void
    {
        [$tenantA, $vendorA, $currencyA] = $this->seedRelationship();
        [, $vendorB] = $this->seedRelationship(seedTenant: $tenantA);

        $payout = Payout::factory()->create([
            'tenant_id' => $tenantA->id,
            'vendor_id' => $vendorA->id,
            'currency_id' => $currencyA->id,
        ]);

        $found = $this->service->findPayoutForVendor($tenantA->id, $vendorB->id, $payout->id);
        $this->assertNull($found);
    }

    public function test_unapproved_relationship_aborts_404(): void
    {
        [$tenant, $vendor, $currency] = $this->seedRelationship(approved: false);

        try {
            $this->service->listSettlementsForVendor($tenant->id, $vendor->id);
            $this->fail('Expected 404 for unapproved relationship.');
        } catch (\Throwable $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
    }

    // --- Helpers -------------------------------------------------------

    /**
     * @return array{0: Tenant, 1: Vendor, 2: Currency}
     */
    private function seedRelationship(?Tenant $seedTenant = null, bool $approved = true): array
    {
        $tenant = $seedTenant ?? Tenant::factory()->create();
        $vendor = Vendor::factory()->create();
        $currency = Currency::factory()->create();

        \DB::table('tenant_vendors')->insert([
            'tenant_id' => $tenant->id,
            'vendor_id' => $vendor->id,
            'status' => $approved ? 2 : 1,
            'commission_percentage' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$tenant, $vendor, $currency];
    }
}
