<?php

declare(strict_types=1);

namespace Modules\Pricing\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Modules\Pricing\App\Enums\ProductPriceType;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * REQ-036-003 — the `active` list filter must actually filter.
 *
 * Both controllers pass the request key `active` into ProductPriceFilter, but
 * the filter method was named `activeOnly()`. eloquentfilter maps a request key
 * to the identically named method, so the filter silently never ran.
 *
 * Renaming alone was not enough: the old body returned an unfiltered query for
 * a falsy value, so `active=0` would still have listed everything. This test
 * pins both directions.
 *
 * "Active" is a time window, not a column — product_prices has no is_active
 * flag. NULL start_at/end_at mean open-ended, so a row with both NULL is always
 * active.
 */
class ProductPriceActiveFilterTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private TenantAdmin $tenantAdmin;

    private Vendor $vendor;

    private VendorAdmin $vendorAdmin;

    private int $variantId = 800;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'PACTIVE',
            'email' => 'pactive@example.test',
            'phone' => '+6400000001',
            'is_active' => 1,
        ]);

        $this->tenantAdmin = TenantAdmin::create([
            'tenant_id' => $this->tenant->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $this->tenant->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Active Filter Tenant Admin',
            'username' => 'pactive_tenant',
            'email' => 'pactive.tenant@example.test',
            'phone' => '+6400000002',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $this->vendor = Vendor::create([
            'slug' => 'pactive-vendor',
            'email' => 'pactive-vendor@example.test',
            'phone' => '+6400000003',
            'is_active' => 1,
        ]);

        $this->vendorAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => VendorRole::create([
                'vendor_id' => $this->vendor->id,
                'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Active Filter Vendor Admin',
            'email' => 'pactive.vendor@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        TenantVendor::create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);

        DB::table('product_variants')->insert([
            'id' => $this->variantId,
            'product_id' => 1,
            'tenant_id' => $this->tenant->id,
            'sku' => 'PACTIVE-VARIANT',
            'price' => 50.00,
            'is_active' => 1,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * min_quantity varies per row only to satisfy the composite unique index
     * on (variant_id, tenant_id, vendor_id, type, min_quantity).
     */
    private function insertPrice(?int $vendorId, ?string $startAt, ?string $endAt, int $minQuantity): int
    {
        return DB::table('product_prices')->insertGetId([
            'variant_id' => $this->variantId,
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $vendorId,
            'type' => ProductPriceType::REGULAR->value,
            'price' => 19.99,
            'min_quantity' => $minQuantity,
            'start_at' => $startAt,
            'end_at' => $endAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return array{0:int,1:int,2:int} [in-window, not-yet-started, already-ended]
     */
    private function seedWindowSpread(?int $vendorId): array
    {
        $inWindow = $this->insertPrice($vendorId, null, null, 1);
        $notStarted = $this->insertPrice($vendorId, now()->addDays(5)->toDateTimeString(), null, 2);
        $ended = $this->insertPrice($vendorId, null, now()->subDays(5)->toDateTimeString(), 3);

        return [$inWindow, $notStarted, $ended];
    }

    /**
     * @return int[]
     */
    private function idsFrom(TestResponse $response): array
    {
        return array_map(
            static fn (array $row): int => (int) $row['id'],
            $response->json('data.data') ?? [],
        );
    }

    // ─── Tenant surface ─────────────────────────────────────────────────────

    public function test_tenant_active_1_returns_only_in_window_rows(): void
    {
        [$inWindow, $notStarted, $ended] = $this->seedWindowSpread(null);

        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->getJson('/api/tenant/v1/product-prices?active=1');

        $response->assertOk();
        $ids = $this->idsFrom($response);

        $this->assertContains($inWindow, $ids);
        $this->assertNotContains($notStarted, $ids);
        $this->assertNotContains($ended, $ids);
    }

    public function test_tenant_active_0_returns_only_out_of_window_rows(): void
    {
        [$inWindow, $notStarted, $ended] = $this->seedWindowSpread(null);

        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->getJson('/api/tenant/v1/product-prices?active=0');

        $response->assertOk();
        $ids = $this->idsFrom($response);

        $this->assertNotContains($inWindow, $ids);
        $this->assertContains($notStarted, $ids);
        $this->assertContains($ended, $ids);
    }

    public function test_tenant_omitting_active_returns_every_row(): void
    {
        [$inWindow, $notStarted, $ended] = $this->seedWindowSpread(null);

        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->getJson('/api/tenant/v1/product-prices');

        $response->assertOk();
        $ids = $this->idsFrom($response);

        $this->assertContains($inWindow, $ids);
        $this->assertContains($notStarted, $ids);
        $this->assertContains($ended, $ids);
    }

    // ─── Vendor surface (needs the approved workspace header) ───────────────

    public function test_vendor_active_1_returns_only_in_window_rows(): void
    {
        [$inWindow, $notStarted, $ended] = $this->seedWindowSpread($this->vendor->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/product-prices?active=1');

        $response->assertOk();
        $ids = $this->idsFrom($response);

        $this->assertContains($inWindow, $ids);
        $this->assertNotContains($notStarted, $ids);
        $this->assertNotContains($ended, $ids);
    }

    public function test_vendor_active_0_returns_only_out_of_window_rows(): void
    {
        [$inWindow, $notStarted, $ended] = $this->seedWindowSpread($this->vendor->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/product-prices?active=0');

        $response->assertOk();
        $ids = $this->idsFrom($response);

        $this->assertNotContains($inWindow, $ids);
        $this->assertContains($notStarted, $ids);
        $this->assertContains($ended, $ids);
    }

    /**
     * A row whose window is open at both ends counts as active — the filter
     * must not treat NULL bounds as "outside the window".
     */
    public function test_rows_with_open_ended_windows_count_as_active(): void
    {
        $openEnded = $this->insertPrice(null, null, null, 1);

        $active = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->getJson('/api/tenant/v1/product-prices?active=1');
        $inactive = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->getJson('/api/tenant/v1/product-prices?active=0');

        $this->assertContains($openEnded, $this->idsFrom($active));
        $this->assertNotContains($openEnded, $this->idsFrom($inactive));
    }
}
