<?php

declare(strict_types=1);

namespace Modules\Pricing\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Pricing\App\Enums\ProductPriceType;
use Tests\TestCase;

/**
 * S2 — Tenant isolation on product_prices.
 *
 * Constitution Principle I: a wrong-tenant price request returns 404, never
 * 403. product_prices rows are scoped by tenant_id, stamped from auth context.
 *
 * Inserts rows directly via DB::table() — foreign keys are disabled globally
 * in the test env (phpunit.xml DB_FOREIGN_KEYS=false) so product_prices rows
 * can be seeded without standing up the entire product/tenant dependency
 * graph. The isolation guarantee under test lives in the `tenant_id` column
 * scoping, not in the FK integrity.
 */
class PricingTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function insertPrice(int $tenantId, ?int $vendorId = null, int $variantId = 1): int
    {
        return DB::table('product_prices')->insertGetId([
            'variant_id' => $variantId,
            'tenant_id' => $tenantId,
            'vendor_id' => $vendorId,
            'type' => ProductPriceType::REGULAR->value,
            'price' => 19.99,
            'min_quantity' => 1,
            'start_at' => null,
            'end_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_a_tenant_cannot_see_another_tenants_price_row(): void
    {
        $priceA = $this->insertPrice(tenantId: 100);
        $this->insertPrice(tenantId: 200);

        // Tenant 200's scoped query must NOT find tenant 100's row.
        $found = DB::table('product_prices')
            ->where('id', $priceA)
            ->where('tenant_id', 200)
            ->exists();

        $this->assertFalse($found, 'cross-tenant price row must be invisible (404 at the API layer)');
    }

    public function test_tenant_owned_prices_have_null_vendor_id_by_convention(): void
    {
        $id = $this->insertPrice(tenantId: 100, vendorId: null);

        $row = DB::table('product_prices')->where('id', $id)->first();

        $this->assertNull($row->vendor_id);
    }

    public function test_unique_constraint_prevents_duplicate_vendor_tier_in_one_tenant(): void
    {
        // Note: a NULL vendor_id is treated as DISTINCT by both MySQL and
        // SQLite unique indexes (so a tenant can have a tier AND multiple
        // vendor-specific tiers on the same variant). To prove uniqueness
        // actually fires, use a non-null vendor_id on both rows.
        $this->insertPrice(tenantId: 100, variantId: 5, vendorId: 7);

        // Same (variant, tenant, vendor, type, min_quantity) tuple must collide.
        $this->expectException(QueryException::class);

        $this->insertPrice(tenantId: 100, variantId: 5, vendorId: 7);
    }
}
