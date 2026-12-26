<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Cart\App\Models\Cart;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Enums\InventoryAdjustmentStatus;
use Modules\Inventory\App\Enums\InventoryLocationType;
use Modules\Inventory\App\Enums\InventoryMovementType;
use Modules\Inventory\App\Enums\InventoryReleaseBlockReason;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Events\LowStockThresholdReached;
use Modules\Inventory\App\Events\StockAdjusted;
use Modules\Inventory\App\Events\StockReserved;
use Modules\Inventory\App\Exceptions\InsufficientStockException;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\Inventory\App\Models\InventoryAdjustmentItem;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Inventory\App\Models\InventoryMovement;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvidence;
use Modules\Tenant\App\Models\Tenant;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RejectsModelWriteOnce;
use Tests\TestCase;

class ReservationEngineTest extends TestCase
{
    use RefreshDatabase;
    use RejectsModelWriteOnce;

    private InventoryServiceInterface $service;

    private Tenant $tenant;

    private InventoryLocation $location;

    private InventoryBalance $balance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(InventoryServiceInterface::class);

        $this->tenant = Tenant::create([
            'code' => 'RESV_TST',
            'email' => 'reservation-test@example.test',
            'phone' => '+6100000053',
            'is_active' => 1,
        ]);

        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);

        $this->location = InventoryLocation::create([
            'tenant_id' => $this->tenant->id,
            // `name` is not a column here; the identifier is `code`, and it
            // is NOT NULL.
            'code' => 'RESV-WH-1',
            // InventoryLocationType is int-backed; the string never cast.
            'type' => InventoryLocationType::WAREHOUSE->value,
            'is_active' => 1,
        ]);

        $this->balance = InventoryBalance::create([
            'tenant_id' => $this->tenant->id,
            'variant_id' => 1,
            'location_id' => $this->location->id,
            'on_hand' => 10,
            'reserved' => 0,
        ]);
    }

    public function test_confirmation_and_release_require_the_reservations_own_tenant(): void
    {
        $reservation = $this->service->reserve(1, 4, $this->makeReferenceable(), (int) $this->tenant->id);
        $foreign = clone $reservation;
        $foreign->tenant_id = $this->tenant->id + 1;

        foreach (['confirmReservation', 'releaseReservation'] as $action) {
            try {
                $this->service->{$action}($foreign);
                self::fail("{$action} accepted a different tenant's reservation.");
            } catch (ModelNotFoundException) {
                self::assertSame(InventoryReservationStatus::ACTIVE, $reservation->fresh()->status);
                self::assertSame(4, $this->balance->fresh()->reserved);
                self::assertSame(10, $this->balance->fresh()->on_hand);
                $this->assertDatabaseCount('inventory_movements', 0);
            }
        }
    }

    public function test_expiry_and_numeric_release_stay_in_the_acting_store(): void
    {
        $cart = new Cart;
        $cart->id = 9001;
        $reservation = $this->service->reserve(1, 4, $cart, (int) $this->tenant->id);
        $reservation->update(['expires_at' => now()->subMinute()]);

        $other = Tenant::create([
            'code' => 'RESV_ALT',
            'email' => 'reservation-alt@example.test',
            'phone' => '+6100000054',
            'is_active' => 1,
        ]);
        app(TenantContextInterface::class)->run($other, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, function () use ($reservation): void {
            $this->service->releaseExpiredReservations();
            try {
                $this->service->releaseReservation($reservation->id);
                self::fail('Numeric release crossed the acting store boundary.');
            } catch (ModelNotFoundException) {
                // Expected when the reservation belongs to a different store.
            }
        });
        self::assertSame(InventoryReservationStatus::ACTIVE, $reservation->fresh()->status);
        self::assertSame(4, $this->balance->fresh()->reserved);

        $this->service->releaseReservation($reservation->id);
        self::assertSame(InventoryReservationStatus::RELEASED, $reservation->fresh()->status);
        self::assertSame(0, $this->balance->fresh()->reserved);
    }

    public function test_reservations_require_a_positive_quantity(): void
    {
        foreach ([0, -1] as $quantity) {
            try {
                $this->service->reserve(1, $quantity, $this->makeReferenceable(), (int) $this->tenant->id);
                self::fail('Invalid hold quantity accepted.');
            } catch (\InvalidArgumentException) {
                self::assertSame(0, $this->balance->fresh()->reserved);
                $this->assertDatabaseCount('inventory_reservations', 0);
            }
        }
    }

    public function test_duplicate_hold_confirmation_and_partial_compensations_reconcile_once(): void
    {
        $order = $this->makeReferenceable();
        $reservation = $this->service->reserve(1, 5, $order, (int) $this->tenant->id);
        $retry = $this->service->reserve(1, 5, $order, (int) $this->tenant->id);
        self::assertTrue($reservation->is($retry));
        self::assertSame(5, $this->balance->fresh()->reserved);

        $this->service->confirmReservation($reservation);
        $this->service->confirmReservation($retry);
        self::assertSame(5, $this->balance->fresh()->on_hand);

        self::assertSame(2, $this->service->compensateConfirmedReservation($reservation, 'reduction', 2));
        self::assertSame(2, $this->service->compensateConfirmedReservation($reservation, 'reduction', 5));
        self::assertSame(7, $this->balance->fresh()->on_hand);
        self::assertSame(3, $this->service->compensateConfirmedReservation($reservation, 'cancellation', 5));
        self::assertSame(0, $this->service->compensateConfirmedReservation($reservation, 'another-cancellation'));
        self::assertSame(10, $this->balance->fresh()->on_hand);
        self::assertSame(0, $this->balance->fresh()->reserved);
        self::assertSame([-5, 2, 3], InventoryMovement::query()->orderBy('id')->pluck('quantity')->all());
        $this->assertDatabaseCount('inventory_reservation_compensations', 2);
    }

    public function test_mismatched_adjustment_tenant_cannot_mutate_another_stores_ledger(): void
    {
        $adjustment = InventoryAdjustment::create([
            'tenant_id' => $this->tenant->id,
            'location_id' => $this->location->id,
            'reason' => 'Stock recount',
            'status' => InventoryAdjustmentStatus::PENDING,
        ]);
        $adjustment->items()->create(['variant_id' => $this->balance->variant_id, 'quantity_change' => 3]);
        $foreign = clone $adjustment;
        $foreign->tenant_id = $this->tenant->id + 1;

        try {
            $this->service->applyAdjustment($foreign);
            self::fail('Adjustment applied across tenants.');
        } catch (ModelNotFoundException) {
            self::assertSame(InventoryAdjustmentStatus::PENDING, $adjustment->fresh()->status);
            self::assertSame(10, $this->balance->fresh()->on_hand);
            $this->assertDatabaseCount('inventory_movements', 0);
        }
    }

    public function test_expiry_retains_order_stock_with_partial_test_handoff_and_records_attention(): void
    {
        $order = $this->makeReferenceable();
        $reservation = $this->service->reserve(1, 5, $order, (int) $this->tenant->id);
        $reservation->update(['expires_at' => now()->subHour()]);
        $parcel = Shipment::create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id, 'status' => 1]);
        ShipmentFulfillmentEvidence::create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id,
            'shipment_id' => $parcel->id, 'source' => 1, 'source_reference' => 'synthetic-expiry-proof', 'source_key' => str_repeat('a', 64),
            'payload_hash' => str_repeat('b', 64), 'status' => 4, 'is_test' => true, 'occurred_at' => now(), 'recorded_at' => now()]);
        $handoffs = app(PhysicalHandoffReadInterface::class);
        self::assertTrue($handoffs->hasForOrder((int) $this->tenant->id, (int) $order->id));
        self::assertFalse($handoffs->hasForOrder((int) $this->tenant->id, (int) $order->id, includeTest: false));

        $this->service->releaseExpiredReservations();
        $this->service->releaseReservation($reservation);
        self::assertSame(InventoryReservationStatus::ACTIVE, $reservation->fresh()->status);
        self::assertSame(5, $this->balance->fresh()->reserved);
        self::assertNotNull($reservation->fresh()->release_blocked_at);
        self::assertSame(InventoryReleaseBlockReason::PHYSICAL_OBLIGATION, $reservation->fresh()->release_blocked_reason);
    }

    public function test_packing_and_cart_only_holds_do_not_become_physical_obligations(): void
    {
        $cart = new Cart;
        $cart->id = 9001;
        $reservation = $this->service->reserve(1, 4, $cart, (int) $this->tenant->id);
        $reservation->update(['expires_at' => now()->subHour()]);
        $this->service->releaseExpiredReservations();
        self::assertSame(InventoryReservationStatus::RELEASED, $reservation->fresh()->status);
        self::assertNull($reservation->fresh()->release_blocked_at);
        self::assertSame(0, $this->balance->fresh()->reserved);
    }

    public function test_a_damaged_balance_does_not_create_a_fictitious_sale_movement(): void
    {
        $reservation = $this->service->reserve(1, 4, $this->makeReferenceable(), (int) $this->tenant->id);
        $this->balance->update(['on_hand' => 2]);
        try {
            $this->service->confirmReservation($reservation);
            $this->fail('The balance cannot cover the hold.');
        } catch (InsufficientStockException) {
            $this->assertSame(InventoryReservationStatus::ACTIVE, $reservation->fresh()->status);
            $this->assertSame(4, $this->balance->fresh()->reserved);
            $this->assertDatabaseMissing('inventory_movements', ['reference_id' => $reservation->id, 'reason' => 'reservation_confirmed']);
        }
    }

    public function test_concurrent_reservation_only_one_succeeds_when_stock_insufficient(): void
    {
        $variant = $this->balance->variant_id;

        // First reservation consumes 6 of the 10 available.
        $res1 = $this->service->reserve($variant, 6, $this->makeReferenceable(), (int) $this->tenant->id);
        $this->assertNotNull($res1);
        $this->assertSame(InventoryReservationStatus::ACTIVE, $res1->status);

        // Reload the balance to reflect the first reserve's `reserved` increment.
        $this->balance->refresh();
        $this->assertSame(6, $this->balance->reserved);
        $this->assertSame(10, $this->balance->on_hand);
        // Available = 10 - 6 = 4.

        // Second request tries to reserve 6 of the 4 remaining available →
        // the UPDATE (on_hand - reserved >= qty) fails → InsufficientStockException.
        $this->expectException(InsufficientStockException::class);
        $this->service->reserve($variant, 6, $this->makeReferenceable(), (int) $this->tenant->id);
    }

    /**
     * confirmReservation() decrements both on_hand and reserved, marking the
     * reservation as confirmed and recording a movement. A successful confirm
     * converts the reserved qty into a concrete `out` movement.
     *
     * Scenario:
     *   - on_hand = 10, reserved = 0
     *   - reserve(5) → on_hand = 10, reserved = 5, status = active
     *   - confirmReservation() → on_hand = 5, reserved = 0, status = confirmed
     */
    public function test_confirm_reservation_decrements_both_on_hand_and_reserved(): void
    {
        $variant = $this->balance->variant_id;

        // Reserve 5 units.
        $reservation = $this->service->reserve($variant, 5, $this->makeReferenceable(), (int) $this->tenant->id);
        $this->balance->refresh();
        $this->assertSame(10, $this->balance->on_hand);
        $this->assertSame(5, $this->balance->reserved);

        // Confirm the reservation.
        $this->service->confirmReservation($reservation);

        // Refresh and verify both columns changed.
        $this->balance->refresh();
        $this->assertSame(5, $this->balance->on_hand); // Decremented
        $this->assertSame(0, $this->balance->reserved); // Decremented to 0

        // Verify reservation status is confirmed.
        $reservation->refresh();
        $this->assertSame(InventoryReservationStatus::CONFIRMED, $reservation->status);

        // Verify a movement was recorded.
        $movement = InventoryMovement::where('tenant_id', $this->tenant->id)
            ->where('variant_id', $variant)
            ->where('type', InventoryMovementType::OUT->value)
            ->first();
        $this->assertNotNull($movement);
        // An OUT movement is recorded as a negative delta.
        $this->assertSame(-5, $movement->quantity);
    }

    /**
     * releaseReservation() decrements reserved, floored at 0 via GREATEST().
     * On release, reserved goes to 0 (or stays at its current value if it's
     * already less than the release qty, which shouldn't happen in practice).
     *
     * Scenario:
     *   - on_hand = 10, reserved = 5
     *   - releaseReservation(reservation) → on_hand = 10, reserved = 0
     */
    public function test_release_reservation_floors_reserved_at_zero(): void
    {
        $variant = $this->balance->variant_id;

        // Reserve 5 units.
        $reservation = $this->service->reserve($variant, 5, $this->makeReferenceable(), (int) $this->tenant->id);
        $this->balance->refresh();
        $this->assertSame(5, $this->balance->reserved);

        // Release the reservation.
        $this->service->releaseReservation($reservation);

        // Refresh and verify reserved is now 0 (floored by GREATEST).
        $this->balance->refresh();
        $this->assertSame(10, $this->balance->on_hand); // Unchanged
        $this->assertSame(0, $this->balance->reserved); // Floored to 0

        // Verify reservation status is released.
        $reservation->refresh();
        $this->assertSame(InventoryReservationStatus::RELEASED, $reservation->status);
    }

    public function test_a_recount_reads_each_locked_balance_once_and_reports_only_threshold_crossings(): void
    {
        $this->balance->update(['low_stock_threshold' => 8]);
        $other = InventoryBalance::create([
            'tenant_id' => $this->tenant->id, 'location_id' => $this->location->id,
            'variant_id' => 2, 'on_hand' => 4, 'reserved' => 0, 'low_stock_threshold' => 8,
        ]);
        $adjustment = InventoryAdjustment::create([
            'tenant_id' => $this->tenant->id, 'location_id' => $this->location->id,
            'reason' => 'Warehouse recount', 'status' => InventoryAdjustmentStatus::PENDING,
        ]);
        $adjustment->items()->createMany([
            ['variant_id' => $this->balance->variant_id, 'quantity_change' => -3],
            ['variant_id' => $other->variant_id, 'quantity_change' => 2],
        ]);
        Event::fake([LowStockThresholdReached::class, StockAdjusted::class]);
        DB::enableQueryLog();
        try {
            $this->service->applyAdjustment($adjustment);
            $reads = collect(DB::getQueryLog())->filter(fn ($query) => str_starts_with($query['query'], 'select')
                && str_contains($query['query'], 'inventory_balances'));
        } finally {
            DB::disableQueryLog();
        }
        Event::assertDispatchedTimes(LowStockThresholdReached::class, 1);
        Event::assertDispatched(LowStockThresholdReached::class,
            fn ($event) => $event->balance->is($this->balance) && $event->balance->available === 7);
        $this->assertSame(6, $other->refresh()->on_hand);
        $this->assertCount(2, $reads);
    }

    public function test_refused_hold_and_confirmation_preserve_the_balance_for_retry(): void
    {
        $order = $this->makeReferenceable();
        $reserve = fn () => $this->service->reserve(1, 4, $order, (int) $this->tenant->id);
        Event::fake([StockReserved::class]);
        $this->rejectOnce(InventoryReservation::class, 'creating', $reserve);
        $this->assertSame(0, $this->balance->refresh()->reserved);
        $this->assertSame(0, InventoryReservation::count());
        Event::assertNotDispatched(StockReserved::class);

        $hold = $reserve();
        $confirm = fn () => $this->service->confirmReservation($hold);
        $this->rejectOnce(InventoryReservation::class, 'updating', $confirm);
        $this->assertSame(InventoryReservationStatus::ACTIVE, $hold->refresh()->status);
        $this->assertSame(10, $this->balance->refresh()->on_hand);
        $this->assertSame(4, $this->balance->reserved);
        $this->assertSame(0, InventoryMovement::count());

        $confirm();
        $confirm();
        $this->assertSame(6, $this->balance->refresh()->on_hand);
        $this->assertSame(0, $this->balance->reserved);
        $this->assertSame(1, InventoryMovement::count());
        Event::assertDispatchedTimes(StockReserved::class, 1);
    }

    public static function adjustmentWrites(): array
    {
        return [
            'quantity evidence' => [InventoryAdjustmentItem::class, 'updating'],
            'movement' => [InventoryMovement::class, 'creating'],
            'applied status' => [InventoryAdjustment::class, 'updating'],
        ];
    }

    /**
     * applyAdjustment() applies adjustment items to the balance and marks
     * the adjustment as applied. A second call on the same adjustment is
     * idempotent: it must not double-apply the same delta.
     *
     * Implementation note: The code checks adjustment.status.isApplied() before
     * applying, so a second call on an already-applied adjustment becomes a
     * no-op (early return). This test verifies that the idempotency guard
     * prevents duplicate movements.
     *
     * Scenario:
     *   - on_hand = 10, status = pending
     *   - applyAdjustment() with +3 → on_hand = 13, status = applied
     *   - applyAdjustment() again → on_hand = 13 (no change), only one movement
     */
    #[DataProvider('adjustmentWrites')]
    public function test_apply_adjustment_second_call_is_idempotent(string $model, string $event): void
    {
        // Create an adjustment with one item: +3 to variant 1.
        $adjustment = InventoryAdjustment::create([
            'tenant_id' => $this->tenant->id,
            'location_id' => $this->location->id,
            'reason' => 'Stock recount correction',
            'notes' => 'Found 3 extra units',
            'status' => InventoryAdjustmentStatus::PENDING->value,
        ]);

        InventoryAdjustmentItem::create([
            'adjustment_id' => $adjustment->id,
            'variant_id' => $this->balance->variant_id,
            'quantity_change' => 3,
        ]);

        Event::fake([StockAdjusted::class]);

        $this->rejectOnce($model, $event, fn () => $this->service->applyAdjustment($adjustment));
        $this->assertSame(10, $this->balance->refresh()->on_hand);
        $this->assertSame(InventoryAdjustmentStatus::PENDING, $adjustment->refresh()->status);
        $this->assertSame(0, InventoryMovement::count());
        Event::assertNotDispatched(StockAdjusted::class);

        // First successful apply.
        $this->service->applyAdjustment($adjustment);

        $this->balance->refresh();
        $this->assertSame(13, $this->balance->on_hand); // 10 + 3
        $adjustment->refresh();
        $this->assertSame(InventoryAdjustmentStatus::APPLIED, $adjustment->status);

        // Count movements after first apply.
        $movementCount1 = InventoryMovement::where('tenant_id', $this->tenant->id)
            ->where('variant_id', $this->balance->variant_id)
            ->count();
        $this->assertSame(1, $movementCount1);

        // Second apply (idempotency check).
        $this->service->applyAdjustment($adjustment);

        $this->balance->refresh();
        $this->assertSame(13, $this->balance->on_hand); // Still 13 (not 16)
        $adjustment->refresh();
        $this->assertSame(InventoryAdjustmentStatus::APPLIED, $adjustment->status);

        // Verify no duplicate movement was created.
        $movementCount2 = InventoryMovement::where('tenant_id', $this->tenant->id)
            ->where('variant_id', $this->balance->variant_id)
            ->count();
        $this->assertSame(1, $movementCount2); // Still 1, not 2
        Event::assertDispatchedTimes(StockAdjusted::class, 1);
        Event::assertDispatched(StockAdjusted::class, fn (StockAdjusted $event) => $event->adjustment->status === InventoryAdjustmentStatus::APPLIED);
    }

    /**
     * InventoryService::reserve() types its reference as an Eloquent Model —
     * an anonymous stub with getMorphClass()/getKey() is not one, and the
     * call never got past the signature. A real order is what reserves
     * stock in production anyway.
     */
    private function makeReferenceable(): Model
    {
        return Order::factory()->create(['tenant_id' => $this->tenant->id]);
    }
}
