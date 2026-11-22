<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Cart\Tests\Concerns\CreatesActiveVariant;
use Modules\Inventory\App\Contracts\CheckoutStockReadInterface;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Enums\InventoryLocationType;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Tenant\App\Enums\TenantBranchStatus;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class CheckoutStockReadTest extends TestCase
{
    use CreatesActiveVariant, RefreshDatabase;

    private Tenant $tenant;

    private int $variantId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        $this->variantId = (int) $this->createActiveVariant((int) $this->tenant->id)->id;
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    public function test_inactive_and_secondary_positive_balances_cannot_substitute_for_checkout_stock(): void
    {
        $inactive = $this->location('inactive', false);
        $default = $this->location('default');
        $secondary = $this->location('secondary');
        $this->balance($inactive, 100); // Misleading first balance previously returned by getBalance().
        $this->balance($secondary, 100);
        $this->balance($default, 0);
        self::assertSame($default->id, app(InventoryServiceInterface::class)->getDefaultLocation($this->tenant->id)->id);
        self::assertFalse($this->available(1));
    }

    public function test_checkout_positive_stock_is_not_hidden_by_first_inserted_secondary_zero_balance(): void
    {
        $default = $this->location('default');
        $secondary = $this->location('secondary');
        $this->balance($secondary, 0);
        $this->balance($default, 10);
        self::assertTrue($this->available(10));
        self::assertFalse($this->available(11));
    }

    public function test_checkout_reads_prefer_the_default_branch_and_ignore_retired_branches(): void
    {
        $retiredBranch = DB::table('tenant_branches')->insertGetId(['tenant_id' => $this->tenant->id, 'status' => TenantBranchStatus::ARCHIVED->value]);
        $defaultBranch = DB::table('tenant_branches')->insertGetId(['tenant_id' => $this->tenant->id,
            'status' => TenantBranchStatus::ACTIVE->value, 'default_for_tenant_id' => $this->tenant->id]);
        $retired = $this->location('retired');
        $retired->update(['tenant_branch_id' => $retiredBranch]);
        $retiredBalance = $this->balance($retired, 100);
        $secondary = $this->location('secondary');
        $this->balance($secondary, 100);
        $default = $this->location('preferred');
        $default->update(['tenant_branch_id' => $defaultBranch]);
        $defaultBalance = $this->balance($default, 0);

        self::assertSame($default->id, app(InventoryServiceInterface::class)->getDefaultLocation($this->tenant->id)->id);
        self::assertFalse($this->available(1));
        $defaultBalance->update(['on_hand' => 4]);
        self::assertTrue($this->available(4));
        self::assertFalse($this->available(5));
        self::assertNotContains($retiredBalance->id, InventoryBalance::atCheckoutLocation()->pluck('id'));
    }

    public function test_same_oldest_active_location_of_any_type_and_exact_unreserved_quantity_are_used(): void
    {
        $store = $this->location('store', true, InventoryLocationType::STORE);
        $warehouse = $this->location('warehouse');
        $this->balance($warehouse, 100);
        $balance = $this->balance($store, 10, 3);
        self::assertSame($store->id, app(InventoryServiceInterface::class)->getDefaultLocation($this->tenant->id)->id);
        self::assertTrue($this->available(7));
        self::assertFalse($this->available(8));
        $balance->update(['reserved' => 10]);
        self::assertFalse($this->available(1));
    }

    public function test_missing_location_and_balance_fail_closed_without_any_inventory_write(): void
    {
        $writes = [];
        DB::listen(function ($query) use (&$writes): void {
            if (preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        self::assertFalse($this->available(1));
        self::assertSame([], $writes);
        self::assertDatabaseCount('inventory_locations', 0);
        self::assertDatabaseCount('inventory_balances', 0);
        self::assertDatabaseCount('inventory_reservations', 0);
        self::assertDatabaseCount('inventory_movements', 0);
        $this->location('empty');
        $writes = [];
        self::assertFalse($this->available(1));
        self::assertSame([], $writes);
        self::assertDatabaseCount('inventory_balances', 0);
    }

    public function test_missing_context_wrong_tenant_and_wrong_variant_ownership_never_report_stock(): void
    {
        $location = $this->location('default');
        $this->balance($location, 10);
        $other = Tenant::factory()->create();
        self::assertFalse(app(CheckoutStockReadInterface::class)->available($other->id, $this->variantId, 1));
        $otherVariantId = $other->run(fn () => $this->createActiveVariant($other->id)->id);
        // Even an inconsistent balance row must not authorize another store's variant.
        InventoryBalance::create(['tenant_id' => $this->tenant->id, 'variant_id' => $otherVariantId, 'location_id' => $location->id, 'on_hand' => 50, 'reserved' => 0]);
        self::assertFalse(app(CheckoutStockReadInterface::class)->available($this->tenant->id, $otherVariantId, 1));
        app(TenantContextInterface::class)->end();
        self::assertFalse($this->available(1));
    }

    public function test_invalid_ids_or_nonpositive_quantities_fail_closed(): void
    {
        $this->balance($this->location('default'), 10);
        self::assertFalse($this->available(0));
        self::assertFalse($this->available(-1));
        self::assertFalse(app(CheckoutStockReadInterface::class)->available(0, $this->variantId, 1));
        self::assertFalse(app(CheckoutStockReadInterface::class)->available($this->tenant->id, 0, 1));
        self::assertFalse(app(CheckoutStockReadInterface::class)->available($this->tenant->id, PHP_INT_MAX, 1));
    }

    private function available(int $quantity): bool
    {
        return app(CheckoutStockReadInterface::class)->available((int) $this->tenant->id, $this->variantId, $quantity);
    }

    private function location(string $code, bool $active = true, InventoryLocationType $type = InventoryLocationType::WAREHOUSE): InventoryLocation
    {
        return InventoryLocation::create(['tenant_id' => $this->tenant->id, 'code' => $code, 'is_active' => (int) $active, 'type' => $type]);
    }

    private function balance(InventoryLocation $location, int $onHand, int $reserved = 0): InventoryBalance
    {
        return InventoryBalance::create(['tenant_id' => $this->tenant->id, 'variant_id' => $this->variantId, 'location_id' => $location->id, 'on_hand' => $onHand, 'reserved' => $reserved]);
    }
}
