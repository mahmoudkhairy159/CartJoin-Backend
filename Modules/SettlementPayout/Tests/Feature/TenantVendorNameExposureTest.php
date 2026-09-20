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
use Modules\Vendor\App\Models\TenantVendor;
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

    /**
     * The three payloads also carry `tenant_vendor_id` — the `tenant_vendors`
     * row id, which is what `/tenant-vendors/{id}` takes. It comes from a
     * correlated subquery scoped to the same `$tenantId` the surrounding read
     * already filters on, so a vendor associated with several tenants resolves
     * to *this* tenant's association row.
     *
     * Each case also pins a handful of real columns, because `addSelect()` on
     * a query with no explicit `select()` would make the subquery the only
     * selected column and silently blank the rest of the payload.
     */
    public function test_settlement_payloads_carry_this_tenants_association_id(): void
    {
        $mine = TenantVendor::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
        ]);

        // A second tenant associated with the same vendor. Its association row
        // must never surface on this tenant's payloads.
        $otherTenant = Tenant::create([
            'code' => 'VNAME_OTHER',
            'email' => 'vname-other@example.test',
            'phone' => '+1000000402',
            'is_active' => 1,
        ]);
        $theirs = TenantVendor::factory()->create([
            'tenant_id' => $otherTenant->id,
            'vendor_id' => $this->vendor->id,
        ]);
        $this->assertNotSame($mine->id, $theirs->id);

        $statement = Settlement::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id,
            'status' => SettlementStatus::CLOSED->value,
        ]);

        $index = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/settlements');
        $index->assertOk();
        $index->assertJsonPath('data.data.0.tenant_vendor_id', $mine->id);
        $index->assertJsonPath('data.data.0.settlement_number', $statement->settlement_number);
        $index->assertJsonPath('data.data.0.gross_amount', (string) $statement->gross_amount);
        $index->assertJsonPath('data.data.0.vendor_name', 'Northwind Supplies');

        $show = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/settlements/'.$statement->id);
        $show->assertOk();
        $show->assertJsonPath('data.tenant_vendor_id', $mine->id);
        $show->assertJsonPath('data.settlement_number', $statement->settlement_number);
        $show->assertJsonPath('data.net_amount', (string) $statement->net_amount);

        $payout = Payout::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'settlement_id' => $statement->id,
            'currency_id' => $this->currency->id,
        ]);

        $payoutIndex = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/payouts');
        $payoutIndex->assertOk();
        $payoutIndex->assertJsonPath('data.data.0.tenant_vendor_id', $mine->id);
        $payoutIndex->assertJsonPath('data.data.0.payout_number', $payout->payout_number);
        $payoutIndex->assertJsonPath('data.data.0.amount', (string) $payout->amount);

        $payoutShow = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/payouts/'.$payout->id);
        $payoutShow->assertOk();
        $payoutShow->assertJsonPath('data.tenant_vendor_id', $mine->id);
        $payoutShow->assertJsonPath('data.payout_number', $payout->payout_number);
        $payoutShow->assertJsonPath('data.amount', (string) $payout->amount);

        $setting = TenantVendorSettlementSetting::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id,
        ]);

        $settingIndex = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/settlement-settings');
        $settingIndex->assertOk();
        $settingIndex->assertJsonPath('data.data.0.tenant_vendor_id', $mine->id);
        $settingIndex->assertJsonPath('data.data.0.timezone', $setting->timezone);
        $settingIndex->assertJsonPath(
            'data.data.0.minimum_payout_amount',
            (string) $setting->minimum_payout_amount,
        );

        $settingShow = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/settlement-settings/'.$this->vendor->id);
        $settingShow->assertOk();
        $settingShow->assertJsonPath('data.tenant_vendor_id', $mine->id);
        $settingShow->assertJsonPath('data.timezone', $setting->timezone);
        $settingShow->assertJsonPath('data.payout_delay_days', $setting->payout_delay_days);
    }

    public function test_settlement_payloads_null_the_association_id_when_the_vendor_is_unassociated(): void
    {
        $statement = Settlement::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id,
            'status' => SettlementStatus::CLOSED->value,
        ]);

        $show = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/settlements/'.$statement->id);
        $show->assertOk();
        $show->assertJsonPath('data.tenant_vendor_id', null);
        $show->assertJsonPath('data.vendor_id', $this->vendor->id);
        $show->assertJsonPath('data.settlement_number', $statement->settlement_number);
    }
}
