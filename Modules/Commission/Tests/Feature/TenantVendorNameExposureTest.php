<?php

declare(strict_types=1);

namespace Modules\Commission\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Currency\App\Models\Currency;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * Companion to the SettlementPayout case of the same name: the tenant
 * commission and adjustment payloads carried a bare `vendor_id`, so the
 * dashboard could only render `#37`. They now expose `vendor_name` from the
 * eager-loaded (translatable) vendor relation, with `vendor_id` untouched.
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
            'code' => 'CVNAME_TENANT',
            'email' => 'cvname@example.test',
            'phone' => '+1000000500',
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
            'username' => 'cvname-admin',
            'email' => 'cvname-admin@example.test',
            'phone' => '+1000000501',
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

    public function test_commission_index_and_show_expose_the_vendor_name(): void
    {
        $commission = OrderItemCommission::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id,
        ]);

        $index = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/commissions');
        $index->assertOk();
        $index->assertJsonPath('data.data.0.vendor_id', $this->vendor->id);
        $index->assertJsonPath('data.data.0.vendor_name', 'Northwind Supplies');

        $show = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/commissions/'.$commission->id);
        $show->assertOk();
        $show->assertJsonPath('data.vendor_id', $this->vendor->id);
        $show->assertJsonPath('data.vendor_name', 'Northwind Supplies');
    }

    public function test_commission_adjustment_index_exposes_the_vendor_name(): void
    {
        CommissionAdjustment::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id,
        ]);

        $index = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/commission-adjustments');
        $index->assertOk();
        $index->assertJsonPath('data.data.0.vendor_id', $this->vendor->id);
        $index->assertJsonPath('data.data.0.vendor_name', 'Northwind Supplies');
    }
}
