<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Services\VendorFulfillment;
use Tests\TestCase;

final class VendorFulfillmentRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_overnight_window_and_delivery_area_are_specific_to_the_tenant_link(): void
    {
        $vendor = Vendor::factory()->create();
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        TenantVendor::create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => TenantVendorStatus::APPROVED, 'fulfillment_settings' => [
            'timezone' => 'UTC',
            'hours' => [['day' => 1, 'opens' => '22:00', 'closes' => '02:00']],
            'delivery_areas' => [['country' => 'EG', 'city' => 'Cairo']],
        ]]);
        TenantVendor::create(['tenant_id' => $other->id, 'vendor_id' => $vendor->id, 'status' => TenantVendorStatus::APPROVED]);
        $fulfillment = app(VendorFulfillment::class);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-24 01:00', 'UTC'));
        self::assertNull($fulfillment->unavailableReason($tenant->id, $vendor->id, ['country' => 'EG', 'city' => 'cairo']));
        self::assertSame(__('vendor::fulfillment.outside-area'), $fulfillment->unavailableReason($tenant->id, $vendor->id, ['country' => 'EG', 'city' => 'Giza']));
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-24 02:00', 'UTC'));
        self::assertSame(__('vendor::fulfillment.closed'), $fulfillment->unavailableReason($tenant->id, $vendor->id, ['country' => 'EG', 'city' => 'Cairo']));
        self::assertNull($fulfillment->unavailableReason($other->id, $vendor->id, ['country' => 'EG', 'city' => 'Giza']));
    }

    public function test_a_restricted_vendor_losing_all_assignments_cannot_use_the_default_warehouse(): void
    {
        $vendor = Vendor::factory()->create();
        $tenant = Tenant::factory()->create();
        $link = TenantVendor::create([
            'tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => TenantVendorStatus::APPROVED,
        ]);
        $warehouse = app(InventoryServiceInterface::class)->getDefaultLocation($tenant->id);
        $locations = InventoryLocation::query()->whereKey($warehouse->id);
        $fulfillment = app(VendorFulfillment::class);

        self::assertTrue($fulfillment->scopeLocations(clone $locations, $vendor->id)->exists());
        $link->requires_branch_assignment = 1;
        $link->save();

        self::assertTrue($fulfillment->hasBranchRestrictions($tenant->id, $vendor->id));
        self::assertFalse($fulfillment->scopeLocations(clone $locations, $vendor->id)->exists());
        self::assertFalse($fulfillment->scopeLocations($locations, $vendor->id, stock: true)->exists());
    }
}
