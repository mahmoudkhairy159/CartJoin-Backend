<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Admin\App\Models\Admin;
use Modules\Inventory\App\Enums\InventoryAdjustmentStatus;
use Modules\Inventory\App\Enums\InventoryLocationType;
use Modules\Inventory\App\Enums\InventoryMovementType;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Inventory\App\Models\InventoryMovement;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Enums\TenantBranchStatus;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantBranch;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use RuntimeException;
use Tests\TestCase;

final class InventoryWorkspaceEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private const BALANCES = '/api/tenant/v1/inventory/balances';

    private const LOCATIONS = '/api/tenant/v1/inventory/locations';

    private const ADJUSTMENTS = '/api/vendor/v1/inventory/adjustments';

    private const TENANT_ADJUSTMENTS = '/api/tenant/v1/inventory/adjustments';

    private const MOVEMENTS = '/api/tenant/v1/inventory/movements';

    private Tenant $tenant;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $this->vendor = Vendor::factory()->create(['is_active' => 1]);
        TenantVendor::create([
            'tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'status' => TenantVendorStatus::APPROVED,
        ]);
    }

    private function stock(Tenant $tenant, ?int $branch = null, int $onHand = 10): InventoryBalance
    {
        $product = Product::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => $this->vendor->id]);
        $variant = ProductVariant::factory()->create(['tenant_id' => $tenant->id, 'product_id' => $product->id]);
        $location = InventoryLocation::create([
            'tenant_id' => $tenant->id, 'tenant_branch_id' => $branch, 'code' => 'WH-'.$variant->id,
            'type' => InventoryLocationType::WAREHOUSE, 'is_active' => 1,
        ]);

        return InventoryBalance::create([
            'tenant_id' => $tenant->id, 'variant_id' => $variant->id, 'location_id' => $location->id,
            'on_hand' => $onHand, 'reserved' => 1, 'low_stock_threshold' => 2,
        ]);
    }

    private function asStaff(bool $restricted = false): TenantAdmin
    {
        $id = $this->tenant->id;
        $role = TenantRole::create(['tenant_id' => $id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $staff = TenantAdmin::factory()->create(['tenant_id' => $id, 'role_id' => $role->id]);
        $staff->forceFill(['branch_access_restricted' => $restricted])->save();
        $this->actingAs($staff, 'tenant-api');

        return $staff;
    }

    private function asVendor(): VendorAdmin
    {
        $actor = VendorAdmin::factory()->create(['vendor_id' => $this->vendor->id]);
        $this->actingAs($actor, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);

        return $actor;
    }

    public function test_admin_balance_list_supports_cross_tenant_filters_labels_and_camel_case_page_size(): void
    {
        $this->stock($this->tenant);
        $wanted = $this->stock(Tenant::factory()->create(), onHand: 3);
        $this->actingAs(Admin::factory()->create(), 'admin-api');
        $url = '/api/admin/v1/inventory/balances';
        $this->getJson($url)->assertOk()->assertJsonPath('data.pagination.total', 2);
        $query = http_build_query([
            'tenantId' => $wanted->tenant_id, 'vendorId' => $this->vendor->id,
            'productId' => $wanted->variant->product_id, 'lowStock' => 1, 'perPage' => 500,
        ]);
        $this->getJson($url.'?'.$query)->assertOk()
            ->assertJsonPath('data.pagination.per_page', 100)
            ->assertJsonPath('data.data.*.id', [$wanted->id])
            ->assertJsonPath('data.data.0.variant_label.sku', $wanted->variant->sku)
            ->assertJsonPath('data.data.0.location_label.id', $wanted->location_id);
        $this->getJson($url.'?tenantId[]=1&productId=0&vendorId=x')
            ->assertUnprocessable()->assertJsonValidationErrors(['tenantId', 'productId', 'vendorId']);
    }

    public function test_vendor_balance_scope_checks_variant_and_product_workspace(): void
    {
        $mine = $this->stock($this->tenant);
        $foreign = $this->stock(Tenant::factory()->create());
        InventoryBalance::create([
            'tenant_id' => $this->tenant->id, 'variant_id' => $foreign->variant_id,
            'location_id' => $mine->location_id, 'on_hand' => 77, 'reserved' => 0,
        ]);
        $this->asVendor();
        $url = '/api/vendor/v1/inventory/balances';
        $this->getJson($url.'?perPage=1&per_page=9&vendorId=0&tenantId='.$foreign->tenant_id)
            ->assertOk()->assertJsonPath('data.pagination.per_page', 9)
            ->assertJsonPath('data.data.*.id', [$mine->id])->assertJsonMissingPath('data.data.0.tenant_id');
        $this->getJson($url.'?dateRange[]=broken&productId[]=1')
            ->assertUnprocessable()->assertJsonValidationErrors(['dateRange', 'productId']);
    }

    public function test_transfer_replays_once_and_never_moves_held_stock_or_another_stores_stock(): void
    {
        $stock = $this->stock($this->tenant);
        $foreign = $this->stock(Tenant::factory()->create());
        $destination = InventoryLocation::create([
            'tenant_id' => $this->tenant->id, 'code' => 'DEST',
            'type' => InventoryLocationType::WAREHOUSE, 'is_active' => 1,
        ]);
        $actor = $this->asStaff();
        $url = '/api/tenant/v1/inventory/transfers';
        $request = [
            'idempotency_key' => fake()->uuid(),
            'variant_id' => $stock->variant_id,
            'from_location_id' => $stock->location_id,
            'to_location_id' => $destination->id,
            'quantity' => 3,
        ];

        $this->postJson($url, ['to_location_id' => $foreign->location_id] + $request)->assertNotFound();
        $this->postJson($url, ['variant_id' => $foreign->variant_id] + $request)->assertNotFound();
        $this->postJson($url, ['quantity' => 10] + $request)->assertConflict();
        $this->assertDatabaseCount('inventory_transfer_requests', 0);
        $this->assertDatabaseCount('inventory_movements', 0);

        $id = $this->postJson($url, $request)->assertOk()->json('data.id');
        self::assertNotNull($id);
        $this->postJson($url, $request)->assertOk()->assertJsonPath('data.id', $id);
        $this->postJson($url, ['quantity' => 2] + $request)->assertConflict();

        // Authorization must be rechecked before even a successful replay.
        $actor->forceFill(['branch_access_restricted' => true])->save();
        $this->postJson($url, $request)->assertForbidden();

        $this->assertDatabaseCount('inventory_transfer_requests', 1);
        self::assertSame(7, $stock->fresh()->on_hand);
        self::assertSame(1, $stock->fresh()->reserved);
        self::assertSame(10, $foreign->fresh()->on_hand);
        $this->assertDatabaseHas('inventory_balances', [
            'tenant_id' => $this->tenant->id,
            'variant_id' => $stock->variant_id,
            'location_id' => $destination->id,
            'on_hand' => 3,
            'reserved' => 0,
        ]);
        self::assertSame([-3, 3], InventoryMovement::query()->orderBy('id')->pluck('quantity')->all());
    }

    public function test_tenant_adjustment_persists_before_and_after_values_and_scoped_movement(): void
    {
        $stock = $this->stock($this->tenant);
        $foreign = $this->stock(Tenant::factory()->create());
        $other = InventoryAdjustment::create([
            'tenant_id' => $foreign->tenant_id, 'location_id' => $foreign->location_id, 'reason' => 'Separate store',
        ]);
        $this->asStaff();
        $this->postJson(self::TENANT_ADJUSTMENTS, [
            'reason' => 'Recount', 'items' => [['variant_id' => $foreign->variant_id, 'quantity_change' => -2]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['items.0.variant_id']);
        $created = $this->postJson(self::TENANT_ADJUSTMENTS, [
            'reason' => 'Recount', 'tenant_id' => $foreign->tenant_id, 'location_id' => $foreign->location_id,
            'items' => [['variant_id' => $stock->variant_id, 'quantity_change' => 2]],
        ], ['Accept-Language' => 'en'])->assertOk()->assertJsonPath('statusCode', 200)
            ->assertJsonPath('message', 'Adjustment applied successfully.')
            ->assertJsonPath('data.items.0.quantity_before', 10)->assertJsonPath('data.items.0.quantity_after', 12)
            ->assertJsonPath('data.location_id', $stock->location_id)->assertJsonPath('data.tenant_id', $this->tenant->id)
            ->assertJsonPath('data.status.value', InventoryAdjustmentStatus::APPLIED->value)->json('data.id');
        self::assertSame(12, $stock->refresh()->on_hand);
        self::assertSame(10, $foreign->refresh()->on_hand);
        $this->getJson(self::TENANT_ADJUSTMENTS.'?perPage=4&tenantId='.$foreign->tenant_id)
            ->assertOk()->assertJsonPath('data.pagination.per_page', 4)->assertJsonPath('data.data.*.id', [$created]);
        $this->getJson(self::TENANT_ADJUSTMENTS.'/'.$other->id)->assertNotFound();
        $this->getJson(self::TENANT_ADJUSTMENTS.'/'.$created)->assertOk()->assertJsonPath('data.items.0.quantity_after', 12);
        $query = http_build_query([
            'type' => InventoryMovementType::ADJUSTMENT_IN->value, 'search' => 'Recount', 'perPage' => 7,
            'locationId' => $stock->location_id, 'variantId' => $stock->variant_id,
            'dateRange' => [now()->subDay()->toDateString(), now()->addDay()->toDateString()],
        ]);
        $this->getJson(self::MOVEMENTS.'?'.$query)->assertOk()->assertJsonPath('data.pagination.per_page', 7)
            ->assertJsonPath('data.data.*.reference_id', [$created])->assertJsonPath('data.data.0.quantity', 2);
    }

    public function test_tenant_adjustment_and_movement_filters_validate_per_surface(): void
    {
        $this->asStaff();
        $this->getJson(self::TENANT_ADJUSTMENTS.'?status=9&perPage=x')
            ->assertUnprocessable()->assertJsonValidationErrors(['status', 'perPage']);
        $this->getJson(self::MOVEMENTS.'?type=99&dateRange[]=abc&locationId=0')
            ->assertUnprocessable()->assertJsonValidationErrors(['type', 'dateRange', 'locationId']);
    }

    public function test_tenant_location_creation_preserves_ownership_and_translated_success_response(): void
    {
        $this->asStaff();
        $branch = TenantBranch::forceCreate(['tenant_id' => $this->tenant->id, 'status' => TenantBranchStatus::ACTIVE]);
        $foreign = TenantBranch::forceCreate(['tenant_id' => Tenant::factory()->create()->id, 'status' => TenantBranchStatus::ACTIVE]);
        $payload = [
            'code' => 'WAREHOUSE-1', 'name' => ['en' => 'Warehouse', 'ar' => 'المستودع'],
            'type' => InventoryLocationType::WAREHOUSE->value, 'is_active' => true,
        ];

        $this->postJson(self::LOCATIONS, $payload + ['tenant_branch_id' => $foreign->id])
            ->assertUnprocessable()->assertJsonValidationErrors('tenant_branch_id');
        $this->assertDatabaseMissing('inventory_locations', ['code' => $payload['code']]);

        $this->postJson(self::LOCATIONS, $payload + ['tenant_branch_id' => $branch->id, 'tenant_id' => $foreign->tenant_id], ['Accept-Language' => 'ar'])
            ->assertOk()->assertJsonPath('statusCode', 200)
            ->assertJsonPath('message', 'تم الإنشاء بنجاح')
            ->assertJsonPath('data.code', $payload['code'])
            ->assertJsonPath('data.name', $payload['name']['ar'])
            ->assertJsonPath('data.translations.en.name', $payload['name']['en'])
            ->assertJsonPath('data.translations.ar.name', $payload['name']['ar'])
            ->assertJsonPath('data.tenant_branch_id', $branch->id);
        $this->assertDatabaseHas('inventory_locations', [
            'tenant_id' => $this->tenant->id, 'tenant_branch_id' => $branch->id, 'code' => $payload['code'],
        ]);
    }

    public function test_non_integer_inventory_paths_cannot_resolve_or_change_records(): void
    {
        $stock = $this->stock($this->tenant);
        $this->asStaff();
        $path = self::LOCATIONS.'/'.$stock->location_id.'e0';
        $this->getJson($path)->assertNotFound();
        $this->putJson($path, ['code' => 'CHANGED'])->assertNotFound();
        $this->deleteJson($path)->assertNotFound();
        $this->getJson(self::BALANCES.'/not-a-number')->assertNotFound();
        $this->getJson(self::TENANT_ADJUSTMENTS.'/not-a-number')->assertNotFound();
        $this->assertDatabaseHas('inventory_locations', [
            'id' => $stock->location_id, 'code' => 'WH-'.$stock->variant_id,
        ]);
    }

    public function test_location_validation_is_localized_and_scoped_to_the_acting_store(): void
    {
        $this->asStaff();
        $foreign = Tenant::factory()->create();
        $branch = TenantBranch::forceCreate(['tenant_id' => $foreign->id, 'status' => TenantBranchStatus::ACTIVE]);
        $payload = [
            'code' => 'SHOP',
            'name' => ['en' => 'Shop'],
            'type' => InventoryLocationType::WAREHOUSE->value,
            'is_active' => 1,
        ];
        InventoryLocation::create(['tenant_id' => $foreign->id, 'code' => 'SHOP', 'type' => $payload['type']]);

        $id = $this->postJson(self::LOCATIONS, $payload)->assertOk()->json('data.id');
        $this->postJson(self::LOCATIONS, $payload, ['Accept-Language' => 'ar'])
            ->assertUnprocessable()->assertJsonValidationErrors('code')->assertJsonPath('errors.code.0', 'رمز الموقع مستخدم بالفعل في هذا المتجر.');
        $this->putJson(self::LOCATIONS.'/'.$id, ['code' => 'SHOP'])->assertOk();
        $this->putJson(self::LOCATIONS.'/'.$id, ['tenant_branch_id' => $branch->id], ['Accept-Language' => 'ar'])
            ->assertUnprocessable()->assertJsonValidationErrors('tenant_branch_id')
            ->assertJsonPath('errors.tenant_branch_id.0', 'الفرع المحدد لا يتبع هذا المتجر.');
    }

    public function test_tenant_location_names_round_trip_and_explicitly_cleared_arabic_is_distinct_from_omission(): void
    {
        $this->asStaff();
        $id = $this->postJson(self::LOCATIONS, [
            'code' => 'WAREHOUSE-2', 'name' => ['en' => 'Warehouse', 'ar' => null],
            'type' => InventoryLocationType::WAREHOUSE->value, 'is_active' => 1,
        ], ['Accept-Language' => 'en'])
            ->assertOk()->assertJsonPath('statusCode', 200)
            ->assertJsonPath('message', 'Created successfully')
            ->assertJsonPath('data.translations.en.name', 'Warehouse')
            ->assertJsonMissingPath('data.translations.ar')
            ->json('data.id');

        $url = self::LOCATIONS.'/'.$id;
        $this->putJson($url, ['name' => ['en' => 'Main', 'ar' => 'الرئيسي']])->assertOk();
        $this->putJson($url, ['name' => ['en' => 'Central']])->assertOk();
        $this->getJson($url, ['Accept-Language' => 'ar'])->assertOk()
            ->assertJsonPath('data.name', 'الرئيسي')
            ->assertJsonPath('data.translations.ar.name', 'الرئيسي')
            ->assertJsonPath('data.translations.en.name', 'Central');
        $this->putJson($url, ['name' => ['ar' => null]])->assertOk()
            ->assertJsonPath('data.translations.en.name', 'Central')
            ->assertJsonMissingPath('data.translations.ar');
        $this->assertDatabaseMissing('inventory_location_translations', ['inventory_location_id' => $id, 'locale' => 'ar']);
    }

    public function test_tenant_staff_cannot_clear_another_tenants_location_name(): void
    {
        $foreign = InventoryLocation::create([
            'tenant_id' => Tenant::factory()->create()->id, 'code' => 'FOREIGN',
            'type' => InventoryLocationType::WAREHOUSE, 'ar' => ['name' => 'المستودع'],
        ]);
        $this->asStaff();
        $this->putJson(self::LOCATIONS.'/'.$foreign->id, ['name' => ['ar' => null]])->assertNotFound();
        $this->assertDatabaseHas('inventory_location_translations', [
            'inventory_location_id' => $foreign->id, 'locale' => 'ar', 'name' => 'المستودع',
        ]);
    }

    public function test_location_write_permissions_are_required_before_validation(): void
    {
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM]);
        $staff = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $this->actingAs($staff, 'tenant-api');
        $this->postJson(self::LOCATIONS, [])->assertForbidden();
        $this->putJson(self::LOCATIONS.'/1', [])->assertForbidden();
    }

    public function test_branch_restricted_staff_cannot_write_locations_or_access_adjustments_or_movements(): void
    {
        $this->asStaff(true);
        $this->postJson(self::LOCATIONS, [])->assertForbidden();
        $this->putJson(self::LOCATIONS.'/1', [])->assertForbidden();
        $this->getJson(self::MOVEMENTS)->assertForbidden();
        $this->getJson(self::TENANT_ADJUSTMENTS)->assertForbidden();
        $this->getJson(self::TENANT_ADJUSTMENTS.'/1')->assertForbidden();
        $this->postJson(self::TENANT_ADJUSTMENTS, [])->assertForbidden();
    }

    public function test_vendor_adjustment_permission_is_required_for_both_read_and_write(): void
    {
        $actor = VendorAdmin::factory()->withPermissions(['inventory.balances.show'])
            ->create(['vendor_id' => $this->vendor->id]);
        $this->actingAs($actor, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->getJson('/api/vendor/v1/inventory/balances')->assertOk();
        $this->getJson(self::ADJUSTMENTS)->assertForbidden();
        $this->postJson(self::ADJUSTMENTS, [])->assertForbidden();
    }

    public function test_vendor_variant_denials_are_identical_for_missing_and_foreign_ids(): void
    {
        $stock = $this->stock($this->tenant);
        $foreign = $this->stock(Tenant::factory()->create());
        $otherProduct = Product::factory()->create([
            'tenant_id' => $this->tenant->id, 'vendor_id' => Vendor::factory()->create()->id,
        ]);
        $otherSeller = ProductVariant::factory()->create([
            'tenant_id' => $this->tenant->id, 'product_id' => $otherProduct->id,
        ]);
        $missing = $otherSeller->id + 1000;
        $this->asVendor();

        $denial = null;
        foreach ([[$missing], [$foreign->variant_id], [$otherSeller->id],
            [$stock->variant_id, $foreign->variant_id, $otherSeller->id, $missing]] as $ids) {
            [$response, $queries] = $this->postWithVariantQueryCount(self::ADJUSTMENTS, $ids);
            $response->assertNotFound()->assertJsonPath('statusCode', 404);
            $denial ??= $response->json();
            self::assertSame($denial, $response->json());
            self::assertSame(1, $queries, 'Only the transactional ownership check should read variants.');
        }

        $this->assertDatabaseCount('inventory_adjustments', 0);
        self::assertSame(10, $stock->refresh()->on_hand);
    }

    public function test_tenant_variant_validation_batches_reads_and_reports_original_line_indexes(): void
    {
        $stock = $this->stock($this->tenant);
        $foreign = $this->stock(Tenant::factory()->create());
        $missing = $foreign->variant_id + 1000;
        $this->asStaff();

        foreach ([[$foreign->variant_id], [$missing, $stock->variant_id, $foreign->variant_id, $missing + 1]] as $ids) {
            [$response, $queries] = $this->postWithVariantQueryCount(self::TENANT_ADJUSTMENTS, $ids);
            $response->assertUnprocessable()->assertJsonPath('statusCode', 422);
            $expected = [];
            foreach ($ids as $index => $id) {
                if ($id !== $stock->variant_id) {
                    $expected["items.{$index}.variant_id"] = ['The selected variant does not belong to this tenant.'];
                }
            }
            self::assertSame($expected, $response->json('errors'));
            self::assertSame(1, $queries, 'Validate every row with a single scoped read.');
        }

        $this->withHeader('Accept-Language', 'ar');
        [$arabic, $queries] = $this->postWithVariantQueryCount(self::TENANT_ADJUSTMENTS, [$missing]);
        $arabic->assertUnprocessable();
        self::assertSame(['خيار المنتج المحدد غير متاح في هذا المتجر.'], $arabic->json('errors')['items.0.variant_id']);
        self::assertSame(1, $queries);
        $this->assertDatabaseCount('inventory_adjustments', 0);
    }

    public function test_duplicate_variant_lines_and_nonpositive_ids_are_rejected_before_stock_changes(): void
    {
        $stock = $this->stock($this->tenant);
        foreach ([self::ADJUSTMENTS, self::TENANT_ADJUSTMENTS] as $url) {
            auth()->forgetGuards();
            if ($url === self::ADJUSTMENTS) {
                $this->asVendor();
            } else {
                $this->asStaff();
            }
            [$duplicates, $queries] = $this->postWithVariantQueryCount($url, [$stock->variant_id, (string) $stock->variant_id]);
            $duplicates->assertUnprocessable()->assertJsonValidationErrors(['items.0.variant_id', 'items.1.variant_id']);
            self::assertSame(0, $queries);
            [$invalid, $queries] = $this->postWithVariantQueryCount($url, [0, -1]);
            $invalid->assertUnprocessable()->assertJsonValidationErrors(['items.0.variant_id', 'items.1.variant_id']);
            self::assertSame(0, $queries);
        }

        self::assertSame(10, $stock->refresh()->on_hand);
        $this->assertDatabaseCount('inventory_adjustments', 0);
    }

    private function postWithVariantQueryCount(string $url, array $ids): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->postJson($url, [
                'reason' => 'Recount',
                'items' => array_map(fn ($id) => ['variant_id' => $id, 'quantity_change' => 1], $ids),
            ]);
            $queries = array_filter(DB::getQueryLog(), fn ($entry) => str_contains($entry['query'], 'product_variants'));

            return [$response, count($queries)];
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_failure_after_a_movement_write_rolls_back_the_entire_adjustment(): void
    {
        $stock = $this->stock($this->tenant);
        $this->asVendor();
        $failure = new RuntimeException('Synthetic failure after writing the ledger entry.');
        Event::listen('eloquent.created: '.InventoryMovement::class, fn () => throw $failure);
        $this->withoutExceptionHandling();
        try {
            $this->postJson(self::ADJUSTMENTS, [
                'reason' => 'Recount', 'items' => [['variant_id' => $stock->variant_id, 'quantity_change' => 5]],
            ]);
            self::fail('The write should have failed before committing.');
        } catch (RuntimeException $error) {
            self::assertSame($failure, $error);
        }

        self::assertSame(10, $stock->refresh()->on_hand);
        $this->assertDatabaseCount('inventory_adjustments', 0);
        $this->assertDatabaseCount('inventory_adjustment_items', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_inventory_pages_do_not_issue_extra_queries_per_row(): void
    {
        foreach (range(1, 4) as $index) {
            $stock = $this->stock($this->tenant);
            $adjustment = InventoryAdjustment::create([
                'tenant_id' => $this->tenant->id, 'location_id' => $stock->location_id, 'reason' => 'Recount '.$index,
            ]);
            $adjustment->items()->create(['variant_id' => $stock->variant_id, 'quantity_change' => 3]);
            InventoryMovement::create([
                'tenant_id' => $this->tenant->id, 'location_id' => $stock->location_id,
                'variant_id' => $stock->variant_id, 'quantity' => 3, 'type' => InventoryMovementType::ADJUSTMENT_IN,
                'reason' => $adjustment->reason, 'reference_type' => InventoryAdjustment::class, 'reference_id' => $adjustment->id,
            ]);
        }
        $this->actingAs(Admin::factory()->superAdmin()->create(), 'admin-api');
        $this->assertConstantQueryCount('/api/admin/v1/inventory/balances?perPage=');
        auth()->forgetGuards();
        $this->asVendor();
        $this->assertConstantQueryCount(self::ADJUSTMENTS.'?per_page=');
        $this->assertConstantQueryCount('/api/vendor/v1/inventory/balances?per_page=');
        auth()->forgetGuards();
        $this->asStaff();
        $this->assertConstantQueryCount(self::BALANCES.'?perPage=');
        $this->assertConstantQueryCount(self::TENANT_ADJUSTMENTS.'?perPage=');
        $this->assertConstantQueryCount(self::MOVEMENTS.'?perPage=');
    }

    private function assertConstantQueryCount(string $url): void
    {
        // Warm up route and permission caches before comparing the same endpoint.
        $this->getJson($url.'1')->assertOk();
        $counts = [];
        DB::enableQueryLog();
        try {
            foreach ([1, 4] as $size) {
                DB::flushQueryLog();
                $this->getJson($url.$size)->assertOk()->assertJsonCount($size, 'data.data');
                $counts[$size] = count(DB::getQueryLog());
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        self::assertGreaterThan(0, $counts[1]);
        self::assertSame($counts[1], $counts[4], 'Query count grew with page size for '.$url);
    }

    public function test_tenant_balance_filters_and_detail_respect_branch_and_tenant(): void
    {
        $branch = TenantBranch::forceCreate(['tenant_id' => $this->tenant->id, 'status' => TenantBranchStatus::ACTIVE]);
        $mine = $this->stock($this->tenant, $branch->id, 3);
        $high = $this->stock($this->tenant, $branch->id);
        $outside = $this->stock($this->tenant);
        $foreign = $this->stock(Tenant::factory()->create());
        $staff = $this->asStaff(true);

        $this->getJson(self::BALANCES)->assertOk()->assertJsonPath('data.pagination.total', 0);
        DB::table('tenant_admin_branch_access')->insert([
            'tenant_id' => $this->tenant->id, 'tenant_admin_id' => $staff->id, 'tenant_branch_id' => $branch->id,
        ]);
        $this->getJson(self::BALANCES.'?lowStock=0&perPage=1&page=2')
            ->assertOk()->assertJsonPath('data.pagination.total', 2)->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.pagination.per_page', 1);
        $this->getJson(self::BALANCES.'?lowStock=1&tenantId='.$foreign->tenant_id)
            ->assertOk()->assertJsonPath('data.data.*.id', [$mine->id])->assertJsonPath('data.data.0.available', 2);
        $this->getJson(self::BALANCES.'?locationId='.$high->location_id.'&variantId='.$high->variant_id)
            ->assertOk()->assertJsonPath('data.data.*.id', [$high->id]);
        $this->getJson(self::BALANCES.'/'.$mine->variant_id)->assertOk()->assertJsonPath('data.id', $mine->id);
        $this->getJson(self::BALANCES.'/'.$outside->variant_id)->assertNotFound();
        $this->getJson(self::BALANCES.'/'.$foreign->variant_id)->assertNotFound();
    }

    public function test_tenant_balance_filters_reject_invalid_shapes(): void
    {
        $this->asStaff();
        $this->getJson(self::BALANCES.'?search[]=x&lowStock=9&variantId=-1&locationId[]=1&page=0&perPage=x')
            ->assertUnprocessable()->assertJsonPath('statusCode', 422)
            ->assertJsonValidationErrors(['search', 'lowStock', 'variantId', 'locationId', 'page', 'perPage']);
    }

    public function test_vendor_history_rejects_malformed_filters_and_pagination(): void
    {
        $this->asVendor();
        $this->getJson(self::ADJUSTMENTS.'?search[]=x&status=9&locationId=-1&dateRange[]=abc&page=0&per_page=x')
            ->assertUnprocessable()->assertJsonPath('statusCode', 422)
            ->assertJsonValidationErrors(['search', 'status', 'locationId', 'dateRange', 'page', 'per_page']);
    }

    public function test_vendor_history_hides_lines_and_records_from_the_same_vendor_in_another_workspace(): void
    {
        $mine = $this->stock($this->tenant);
        $foreign = $this->stock(Tenant::factory()->create());
        foreach ([[$mine, $foreign], [$foreign]] as $lines) {
            $adjustment = InventoryAdjustment::create([
                'tenant_id' => $this->tenant->id, 'location_id' => $mine->location_id, 'reason' => 'Recount',
            ]);
            foreach ($lines as $balance) {
                $adjustment->items()->create(['variant_id' => $balance->variant_id, 'quantity_change' => 2]);
            }
        }
        $this->asVendor();
        $query = http_build_query([
            'search' => 'Recount', 'status' => InventoryAdjustmentStatus::PENDING->value,
            'locationId' => $mine->location_id, 'tenantId' => $foreign->tenant_id,
            'dateRange' => [now()->subDay()->toDateString(), now()->addDay()->toDateString()],
            'perPage' => 1, 'per_page' => 4,
        ]);
        $this->getJson(self::ADJUSTMENTS.'?'.$query)->assertOk()
            ->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.pagination.per_page', 4)
            ->assertJsonMissingPath('data.data.0.tenant_id')
            ->assertJsonPath('data.data.0.items.*.variant_id', [$mine->variant_id]);
        $this->getJson(self::ADJUSTMENTS.'?perPage=7')->assertOk()->assertJsonPath('data.pagination.per_page', 7);
    }

    public function test_vendor_requiring_branch_assignment_cannot_fall_back_to_the_default_warehouse(): void
    {
        $stock = $this->stock($this->tenant);
        DB::table('tenant_vendors')->where('tenant_id', $this->tenant->id)->where('vendor_id', $this->vendor->id)
            ->update(['requires_branch_assignment' => 1]);
        $this->asVendor();
        $this->postJson(self::ADJUSTMENTS, [
            'reason' => 'Recount', 'items' => [['variant_id' => $stock->variant_id, 'quantity_change' => 3]],
        ])->assertNotFound();
        self::assertSame(10, $stock->refresh()->on_hand);
        $this->assertDatabaseCount('inventory_adjustments', 0);
    }

    public function test_vendor_adjustment_uses_stock_grant_and_rejects_mixed_workspaces_atomically(): void
    {
        $default = $this->stock($this->tenant);
        $branch = TenantBranch::forceCreate(['tenant_id' => $this->tenant->id, 'status' => TenantBranchStatus::ACTIVE]);
        $assigned = $this->stock($this->tenant, $branch->id);
        $foreign = $this->stock(Tenant::factory()->create());
        DB::table('branch_vendor_access')->insert([
            'tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'branch_id' => $branch->id,
            'can_stock' => 1, 'can_fulfill' => 0,
        ]);
        $actor = $this->asVendor();
        $line = ['variant_id' => $assigned->variant_id, 'quantity_change' => -3];
        $this->postJson(self::ADJUSTMENTS, [
            'reason' => 'Mixed', 'items' => [$line, ['variant_id' => $foreign->variant_id, 'quantity_change' => 5]],
        ])->assertNotFound();
        $this->assertDatabaseCount('inventory_adjustments', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->postJson(self::ADJUSTMENTS, [
            'reason' => 'Damaged', 'items' => [$line], 'tenant_id' => $foreign->tenant_id,
            'location_id' => $default->location_id, 'created_by_id' => 999,
        ], ['Accept-Language' => 'ar'])->assertOk()->assertJsonPath('statusCode', 200)
            ->assertJsonPath('message', 'تم تعديل رصيد المخزون.')
            ->assertJsonPath('data.location_id', $assigned->location_id)
            ->assertJsonPath('data.status.value', InventoryAdjustmentStatus::APPLIED->value)
            ->assertJsonPath('data.items.0.quantity_after', 7);
        self::assertSame(7, $assigned->refresh()->on_hand);
        self::assertSame(10, $default->refresh()->on_hand);
        self::assertSame(10, $foreign->refresh()->on_hand);
        $this->assertDatabaseHas('inventory_movements', [
            'tenant_id' => $this->tenant->id, 'variant_id' => $assigned->variant_id,
            'location_id' => $assigned->location_id, 'quantity' => -3, 'created_by_id' => $actor->id,
        ]);
    }
}
