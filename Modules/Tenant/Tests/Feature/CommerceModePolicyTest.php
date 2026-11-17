<?php

declare(strict_types=1);

namespace Modules\Tenant\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Order\App\Models\Order;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;
use Modules\Tenant\App\Enums\CommerceMode;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

final class CommerceModePolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_mode_disallows_vendor_selling_even_with_an_approved_link(): void
    {
        $store = Tenant::factory()->create();
        TenantSetting::updateOrCreate(['tenant_id' => $store->id], ['vendor_marketplace_enabled' => 0]);
        $vendor = Vendor::factory()->create(['is_active' => 1]);
        TenantVendor::factory()->create(['tenant_id' => $store->id, 'vendor_id' => $vendor->id]);
        $policy = app(CommercePolicyInterface::class);
        self::assertSame(CommerceMode::STORE, $policy->mode((int) $store->id));
        self::assertFalse($policy->canSellVendor((int) $store->id, (int) $vendor->id));
    }

    public function test_marketplace_requires_the_approved_link_in_that_store(): void
    {
        $first = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $vendor = Vendor::factory()->create(['is_active' => 1]);
        TenantVendor::factory()->create(['tenant_id' => $first->id, 'vendor_id' => $vendor->id]);
        $policy = app(CommercePolicyInterface::class);
        self::assertTrue($policy->canSellVendor((int) $first->id, (int) $vendor->id));
        self::assertFalse($policy->canSellVendor((int) $other->id, (int) $vendor->id));
        $vendor->update(['is_active' => 0]);
        self::assertFalse($policy->canSellVendor((int) $first->id, (int) $vendor->id));
    }

    public function test_downgrade_rejects_vendor_obligations_without_mutating_settings(): void
    {
        $store = Tenant::factory()->create();
        $settings = TenantSetting::updateOrCreate(['tenant_id' => $store->id], ['vendor_marketplace_enabled' => 1]);
        $vendor = Vendor::factory()->create();
        TenantVendor::factory()->create(['tenant_id' => $store->id, 'vendor_id' => $vendor->id]);
        try {
            app(TenantSettingServiceInterface::class)->update((int) $store->id, ['vendor_marketplace_enabled' => false]);
            self::fail('Active vendor link was silently downgraded.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('vendor_marketplace_enabled', $e->errors());
        }
        self::assertSame(1, (int) $settings->fresh()->vendor_marketplace_enabled);
        self::assertDatabaseHas('tenant_vendors', ['tenant_id' => $store->id, 'vendor_id' => $vendor->id, 'status' => 2]);
    }

    public function test_empty_marketplace_can_downgrade_and_upgrade_without_replacing_tenant(): void
    {
        $store = Tenant::factory()->create();
        TenantSetting::updateOrCreate(['tenant_id' => $store->id], ['vendor_marketplace_enabled' => 1]);
        $settings = app(TenantSettingServiceInterface::class);
        $settings->update((int) $store->id, ['vendor_marketplace_enabled' => false]);
        self::assertSame(CommerceMode::STORE, app(CommercePolicyInterface::class)->mode((int) $store->id));
        $settings->update((int) $store->id, ['vendor_marketplace_enabled' => true]);
        self::assertSame(CommerceMode::MARKETPLACE, app(CommercePolicyInterface::class)->mode((int) $store->id));
        self::assertSame(1, Tenant::count());
    }

    public function test_store_catalog_hides_vendor_offers_and_keeps_first_party_products(): void
    {
        $store = Tenant::factory()->create();
        $vendor = Vendor::factory()->create(['is_active' => 1]);
        TenantVendor::factory()->create(['tenant_id' => $store->id, 'vendor_id' => $vendor->id]);
        $first = Product::factory()->create(['tenant_id' => $store->id, 'status' => 2, 'published_at' => now()->subMinute()]);
        $thirdParty = Product::factory()->create(['tenant_id' => $store->id, 'vendor_id' => $vendor->id, 'status' => 2, 'published_at' => now()->subMinute()]);
        foreach ([$first, $thirdParty] as $product) {
            ProductVariant::factory()->create(['tenant_id' => $store->id, 'product_id' => $product->id]);
        }
        self::assertSame(2, Product::published()->count());
        DB::table('tenant_settings')->where('tenant_id', $store->id)->update(['vendor_marketplace_enabled' => 0]);
        self::assertSame([$first->id], Product::published()->pluck('id')->all());
    }

    public function test_tenant_settings_api_reports_downgrade_blockers_as_422(): void
    {
        $store = Tenant::factory()->create();
        $vendor = Vendor::factory()->create();
        TenantVendor::factory()->create(['tenant_id' => $store->id, 'vendor_id' => $vendor->id]);
        $role = TenantRole::create(['tenant_id' => $store->id, 'permission_type' => 1]);
        $admin = TenantAdmin::factory()->create(['tenant_id' => $store->id, 'role_id' => $role->id]);
        $this->actingAs($admin, 'tenant-api')->putJson('/api/tenant/v1/settings', ['vendor_marketplace_enabled' => false])->assertUnprocessable()->assertJsonPath('statusCode', 422);
    }

    public function test_downgrade_preserves_the_return_window_even_without_a_return_request(): void
    {
        $store = Tenant::factory()->create();
        $vendor = Vendor::factory()->create();
        TenantSetting::updateOrCreate(['tenant_id' => $store->id], ['vendor_marketplace_enabled' => 1, 'return_window_days' => 14]);
        Order::factory()->create(['tenant_id' => $store->id, 'vendor_id' => $vendor->id, 'status' => 'delivered', 'payable_total' => '100.00']);
        $policy = app(CommercePolicyInterface::class);
        self::assertSame(1, $policy->downgradeBlockers((int) $store->id)['vendor_return_windows']);
        try {
            $policy->assertModeChange((int) $store->id, false);
            self::fail('An unexpired return window was discarded.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('vendor_marketplace_enabled', $e->errors());
        }
        $this->travel(16)->days();
        self::assertArrayNotHasKey('vendor_return_windows', $policy->downgradeBlockers((int) $store->id));
    }
}
