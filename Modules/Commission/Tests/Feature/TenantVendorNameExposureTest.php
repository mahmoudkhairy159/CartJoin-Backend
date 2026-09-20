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
use Modules\Vendor\App\Models\TenantVendor;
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

    /**
     * Both payloads also carry `tenant_vendor_id` — the `tenant_vendors` row
     * id, which is what `/tenant-vendors/{id}` takes. It comes from a
     * correlated subquery scoped to the same `$tenantId` the controller
     * already filters on, so a vendor associated with several tenants resolves
     * to *this* tenant's association row.
     *
     * Real columns are pinned alongside it: `addSelect()` on a query with no
     * explicit `select()` would make the subquery the only selected column and
     * silently blank the rest of the payload.
     */
    public function test_commission_payloads_carry_this_tenants_association_id(): void
    {
        $mine = TenantVendor::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
        ]);

        // A second tenant associated with the same vendor. Its association row
        // must never surface on this tenant's payloads.
        $otherTenant = Tenant::create([
            'code' => 'CVNAME_OTHER',
            'email' => 'cvname-other@example.test',
            'phone' => '+1000000502',
            'is_active' => 1,
        ]);
        $theirs = TenantVendor::factory()->create([
            'tenant_id' => $otherTenant->id,
            'vendor_id' => $this->vendor->id,
        ]);
        $this->assertNotSame($mine->id, $theirs->id);

        $commission = OrderItemCommission::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id,
        ]);

        $index = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/commissions');
        $index->assertOk();
        $index->assertJsonPath('data.data.0.tenant_vendor_id', $mine->id);
        $index->assertJsonPath('data.data.0.order_item_id', $commission->order_item_id);
        $index->assertJsonPath('data.data.0.gross_amount', (string) $commission->gross_amount);
        $index->assertJsonPath('data.data.0.commission_amount', (string) $commission->commission_amount);
        $index->assertJsonPath('data.data.0.vendor_name', 'Northwind Supplies');

        $show = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/commissions/'.$commission->id);
        $show->assertOk();
        $show->assertJsonPath('data.tenant_vendor_id', $mine->id);
        $show->assertJsonPath('data.order_item_id', $commission->order_item_id);
        $show->assertJsonPath('data.commission_amount', (string) $commission->commission_amount);

        $adjustment = CommissionAdjustment::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id,
        ]);

        $adjustments = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/commission-adjustments');
        $adjustments->assertOk();
        $adjustments->assertJsonPath('data.data.0.tenant_vendor_id', $mine->id);
        $adjustments->assertJsonPath('data.data.0.amount', (string) $adjustment->amount);
        $adjustments->assertJsonPath('data.data.0.type', $adjustment->type?->value);
        $adjustments->assertJsonPath('data.data.0.vendor_name', 'Northwind Supplies');
    }

    public function test_commission_payloads_null_the_association_id_when_the_vendor_is_unassociated(): void
    {
        $commission = OrderItemCommission::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'currency_id' => $this->currency->id,
        ]);

        $show = $this->actingAs($this->admin, 'tenant-api')
            ->getJson('/api/tenant/v1/commissions/'.$commission->id);
        $show->assertOk();
        $show->assertJsonPath('data.tenant_vendor_id', null);
        $show->assertJsonPath('data.vendor_id', $this->vendor->id);
        $show->assertJsonPath('data.commission_amount', (string) $commission->commission_amount);
    }
}
