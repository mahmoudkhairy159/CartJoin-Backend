<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Loyalty\App\Enums\LoyaltyReservationStatus;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;
use Modules\Loyalty\App\Models\LoyaltyReservationAllocation;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

/**
 * `LoyaltyCheckoutInterface::attachOrders()` — a multi-vendor checkout splits
 * the buyer's single cart reservation into one child reservation per order.
 *
 * Under test: points and value are apportioned by largest remainder so they
 * sum exactly to the parent; lot allocations are carved FIFO so each lot's
 * `reserved_points` is unchanged; the account's `reserved_points` projection
 * is unchanged; and the unchanged per-order consume()/releaseOrder() act on
 * exactly one child.
 */
final class LoyaltyAttachOrdersSplitTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    public function test_a_cart_reservation_is_split_into_per_order_children_by_loyalty_value(): void
    {
        [$tenant, , , , $user, $account] = $this->loyaltyFixture(accountBalance: 1000);
        $service = app(LoyaltyCheckoutInterface::class);

        // 900 points ≙ 9.00 of value (1 point = 0.01), reserved against cart 9100.
        $preview = $service->preview($tenant->id, $user->id, 9100, 1, 900, '30.00');
        $service->reserve($tenant->id, $user->id, 9100, 1, 900, '30.00', 'cart:9100:1', $preview->policyChecksum);
        $parent = LoyaltyRedemptionReservation::query()->where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame(900, (int) $parent->value_minor);

        // Order A absorbed 6.00 of loyalty value, order B 3.00 (2:1).
        $service->attachOrders($tenant->id, 9100, [
            ['order_id' => 101, 'value' => '6.00'],
            ['order_id' => 102, 'value' => '3.00'],
        ]);

        $parent->refresh();
        $this->assertSame(LoyaltyReservationStatus::SPLIT, $parent->status);
        $this->assertTrue($parent->status->isTerminal());

        $children = LoyaltyRedemptionReservation::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', LoyaltyReservationStatus::ACTIVE->value)
            ->orderBy('order_id')
            ->get();
        $this->assertCount(2, $children);
        $this->assertSame([101, 102], $children->map(fn ($r): int => (int) $r->order_id)->all());
        $this->assertSame([600, 300], $children->map(fn ($r): int => (int) $r->reserved_points)->all());
        $this->assertSame([600, 300], $children->map(fn ($r): int => (int) $r->value_minor)->all());
        foreach ($children as $child) {
            $this->assertSame((int) $parent->id, (int) $child->metadata['parent_reservation_id']);
            $this->assertSame((int) $parent->cart_id, (int) $child->cart_id);
            // Each child's lot allocations sum to its own points.
            $allocated = (int) LoyaltyReservationAllocation::query()->where('reservation_id', $child->id)->sum('points');
            $this->assertSame((int) $child->reserved_points, $allocated);
        }

        // Projections untouched by the split: children == parent.
        $account->refresh();
        $this->assertSame(900, (int) $account->reserved_points);
        $this->assertSame(1000, (int) $account->points_balance);
        $lot = LoyaltyPointLot::query()->where('loyalty_account_id', $account->id)->firstOrFail();
        $this->assertSame(900, (int) $lot->reserved_points);
        $this->assertSame(1000, (int) $lot->remaining_points);
    }

    public function test_points_are_apportioned_by_largest_remainder_and_always_sum_exactly(): void
    {
        [$tenant, , , , $user] = $this->loyaltyFixture(accountBalance: 1000);
        $service = app(LoyaltyCheckoutInterface::class);

        $preview = $service->preview($tenant->id, $user->id, 9200, 1, 1000, '50.00');
        $service->reserve($tenant->id, $user->id, 9200, 1, 1000, '50.00', 'cart:9200:1', $preview->policyChecksum);

        // Checkout allocates the exact 10.00 discount across three equal
        // seller groups, including its deterministic one-cent remainder.
        // Point allocations must preserve that same purchased value.
        $service->attachOrders($tenant->id, 9200, [
            ['order_id' => 201, 'value' => '3.34'],
            ['order_id' => 202, 'value' => '3.33'],
            ['order_id' => 203, 'value' => '3.33'],
        ]);

        $points = LoyaltyRedemptionReservation::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', LoyaltyReservationStatus::ACTIVE->value)
            ->orderBy('order_id')
            ->pluck('reserved_points')
            ->map(fn ($p): int => (int) $p)
            ->all();

        $this->assertSame(1000, array_sum($points));
        $this->assertSame([334, 333, 333], $points);
    }

    public function test_an_order_that_absorbed_no_loyalty_value_gets_no_child(): void
    {
        [$tenant, , , , $user, $account] = $this->loyaltyFixture(accountBalance: 500);
        $service = app(LoyaltyCheckoutInterface::class);

        $preview = $service->preview($tenant->id, $user->id, 9300, 1, 500, '20.00');
        $service->reserve($tenant->id, $user->id, 9300, 1, 500, '20.00', 'cart:9300:1', $preview->policyChecksum);

        $service->attachOrders($tenant->id, 9300, [
            ['order_id' => 301, 'value' => '5.00'],
            ['order_id' => 302, 'value' => '0.00'],
        ]);

        $children = LoyaltyRedemptionReservation::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', LoyaltyReservationStatus::ACTIVE->value)
            ->get();
        $this->assertCount(1, $children);
        $this->assertSame(301, (int) $children->first()->order_id);
        $this->assertSame(500, (int) $children->first()->reserved_points);
        $this->assertSame(500, (int) $account->fresh()->reserved_points);
    }

    public function test_replaying_the_split_is_idempotent(): void
    {
        [$tenant, , , , $user] = $this->loyaltyFixture(accountBalance: 400);
        $service = app(LoyaltyCheckoutInterface::class);

        $preview = $service->preview($tenant->id, $user->id, 9400, 1, 400, '10.00');
        $service->reserve($tenant->id, $user->id, 9400, 1, 400, '10.00', 'cart:9400:1', $preview->policyChecksum);

        $legs = [['order_id' => 401, 'value' => '2.00'], ['order_id' => 402, 'value' => '2.00']];
        $service->attachOrders($tenant->id, 9400, $legs);
        $service->attachOrders($tenant->id, 9400, $legs); // replay: parent is no longer ACTIVE

        $this->assertSame(3, LoyaltyRedemptionReservation::query()->where('tenant_id', $tenant->id)->count()); // parent + 2
    }

    /**
     * The point of the split: confirming one vendor's order debits exactly
     * that order's points, and cancelling a sibling restores exactly its own.
     */
    public function test_children_consume_and_release_independently_through_the_existing_per_order_paths(): void
    {
        [$tenant, , , , $user, $account] = $this->loyaltyFixture(accountBalance: 1000);
        $service = app(LoyaltyCheckoutInterface::class);

        $preview = $service->preview($tenant->id, $user->id, 9500, 1, 900, '30.00');
        $service->reserve($tenant->id, $user->id, 9500, 1, 900, '30.00', 'cart:9500:1', $preview->policyChecksum);
        $service->attachOrders($tenant->id, 9500, [
            ['order_id' => 501, 'value' => '6.00'],
            ['order_id' => 502, 'value' => '3.00'],
        ]);

        // Confirm order 501 → 600 points debited, 300 still reserved for 502.
        $consumed = $service->consume($tenant->id, orderId: 501, idempotencyKey: 'order:501');
        $this->assertSame(600, $consumed->points);

        $account->refresh();
        $this->assertSame(400, (int) $account->points_balance);   // 1000 − 600
        $this->assertSame(300, (int) $account->reserved_points);  // only 502's child

        // Cancel order 502 → its 300 points come back; 501's debit stands.
        $service->releaseOrder($tenant->id, 502, 'order-cancelled:502');

        $account->refresh();
        $this->assertSame(400, (int) $account->points_balance);
        $this->assertSame(0, (int) $account->reserved_points);

        $lot = LoyaltyPointLot::query()->where('loyalty_account_id', $account->id)->firstOrFail();
        $this->assertSame(400, (int) $lot->remaining_points);
        $this->assertSame(0, (int) $lot->reserved_points);

        $this->assertSame(
            LoyaltyReservationStatus::CONSUMED,
            LoyaltyRedemptionReservation::query()->where('order_id', 501)->first()->status,
        );
        $this->assertSame(
            LoyaltyReservationStatus::RELEASED,
            LoyaltyRedemptionReservation::query()->where('order_id', 502)->first()->status,
        );
    }

    public function test_positive_discount_cannot_disappear_when_its_points_round_to_zero(): void
    {
        [$tenant, , , , $user, $account] = $this->loyaltyFixture(accountBalance: 1,
            versionOverrides: ['value_numerator' => 1, 'value_denominator' => 1]);
        $service = app(LoyaltyCheckoutInterface::class);
        $preview = $service->preview($tenant->id, $user->id, 9600, 1, 1, '3.00');
        $service->reserve($tenant->id, $user->id, 9600, 1, 1, '3.00', 'cart:9600', $preview->policyChecksum);
        $before = LoyaltyRedemptionReservation::count();
        try {
            $service->attachOrders($tenant->id, 9600, [
                ['order_id' => 601, 'value' => '0.50'], ['order_id' => 602, 'value' => '0.50'],
            ]);
            self::fail('Expected a split that cannot fund every purchased discount to be rejected');
        } catch (LoyaltyStateConflictException $e) {
            self::assertSame('split_requires_more_points', $e->getTranslationKey());
        }
        self::assertSame($before, LoyaltyRedemptionReservation::count());
        self::assertSame(1, $account->fresh()->reserved_points);
    }
}
