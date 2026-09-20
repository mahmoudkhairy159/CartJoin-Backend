<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Currency\App\Models\Currency;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Models\TenantVendorSettlementSetting;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * The tenant settlement/payout screens rendered every vendor cell as a bare
 * `#37` because the resources emitted `vendor_id` and nothing else. The
 * resources now expose `vendor_name` from an eager-loaded `belongsTo`.
 *
 * The name is translatable (it lives in `vendor_translations`, not on
 * `vendors`), so the controllers eager-load `vendor.translations`. These
 * cases pin the key onto both the index and the show payloads — and pin that
 * `vendor_id` is still there, since this addition removes nothing.
 */
class TenantVendorNameExposureTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private TenantAdmin $admin;

    private Vendor $vendor;

    private Currency $currency;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'VNAME_TENANT',
            'email' => 'vname@example.test',
            'phone' => '+1000000400',
            'is_active' => 1,
        ]);

        $role = TenantRole::create([
            'tenant_id' => $this->tenant->id,
            'permission_type' => 'all',
        ]);

        $this->admin = TenantAdmin::create([
            'tenant_id' => $this->tenant->id,
            'role_id' => $role->id,
            'name' => 'Finance Admin',
            'username' => 'vname-admin',
            'email' => 'vname-admin@example.test',
            'phone' => '+1000000401',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $this->vendor = Vendor::factory()->create();
        $this->vendor->translations()->updateOrCreate(
            ['locale' => 'en'],
            ['name' => 'Northwind Supplies'],
        );

        $this->currency = Currency::factory()->create();
    }

    public function test_settlement_index_and_show_expose_the_vendor_name(): void
    {
        $statement = Settlement::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id,
            'status' => SettlementStatus::CLOSED->value,
        ]);

        $index = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/settlements');
        $index->assertOk();
        $index->assertJsonPath('data.data.0.vendor_id', $this->vendor->id);
        $index->assertJsonPath('data.data.0.vendor_name', 'Northwind Supplies');

        $show = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/settlements/'.$statement->id);
        $show->assertOk();
        $show->assertJsonPath('data.vendor_id', $this->vendor->id);
        $show->assertJsonPath('data.vendor_name', 'Northwind Supplies');
    }

    public function test_payout_index_and_show_expose_the_vendor_name(): void
    {
        $statement = Settlement::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id,
            'status' => SettlementStatus::CLOSED->value,
        ]);

        $payout = Payout::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'settlement_id' => $statement->id,
            'currency_id' => $this->currency->id,
        ]);

        $index = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/payouts');
        $index->assertOk();
        $index->assertJsonPath('data.data.0.vendor_id', $this->vendor->id);
        $index->assertJsonPath('data.data.0.vendor_name', 'Northwind Supplies');

        $show = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/payouts/'.$payout->id);
        $show->assertOk();
        $show->assertJsonPath('data.vendor_id', $this->vendor->id);
        $show->assertJsonPath('data.vendor_name', 'Northwind Supplies');
    }

    public function test_settlement_setting_index_and_show_expose_the_vendor_name(): void
    {
        TenantVendorSettlementSetting::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id,
        ]);

        $index = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/settlement-settings');
        $index->assertOk();
        $index->assertJsonPath('data.data.0.vendor_id', $this->vendor->id);
        $index->assertJsonPath('data.data.0.vendor_name', 'Northwind Supplies');

        $show = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/settlement-settings/'.$this->vendor->id);
        $show->assertOk();
        $show->assertJsonPath('data.vendor_id', $this->vendor->id);
        $show->assertJsonPath('data.vendor_name', 'Northwind Supplies');
    }
}
