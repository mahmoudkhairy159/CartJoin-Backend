<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Loyalty\App\Enums\LoyaltyReservationStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;
use Modules\Loyalty\App\Models\LoyaltyTransaction;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

/**
 * Reservation FIFO + idempotency + terminal-state invariants. US2.
 */
final class LoyaltyReservationLifecycleTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    public function test_reserve_creates_active_reservation_and_projections(): void
    {
        [$tenant, $currency, , , $user, $account] = $this->loyaltyFixture(accountBalance: 1000);
        $service = app(LoyaltyCheckoutInterface::class);

        $preview = $service->preview($tenant->id, $user->id, 1, 1, 500, '500.00');

        $this->travel(2)->minutes();
        $this->freezeTime();
        $result = $service->reserve(
            $tenant->id, $user->id, cartId: 9001, currencyId: 1,
            pointsRequested: 500, cartTotal: '500.00',
            idempotencyKey: 'cart:9001:1', policyChecksum: $preview->policyChecksum,
        );
        self::assertSame(now()->toDateTimeString(), $account->refresh()->last_activity_at->toDateTimeString());

        $this->assertSame(500, $result->reservedPoints);
        $this->assertFalse($result->wasReplay);

        $account->refresh();
        // Reserved points projection must reflect the hold.
        $this->assertSame(500, (int) $account->reserved_points);
        // Balance unchanged until consume.
        $this->assertSame(1000, (int) $account->points_balance);
        $this->assertSame(500, $account->availablePoints());

        $reservation = LoyaltyRedemptionReservation::query()
            ->where('tenant_id', $tenant->id)->first();
        $this->assertNotNull($reservation);
        $this->assertSame(LoyaltyReservationStatus::ACTIVE, $reservation->status);
        $this->assertSame([
            'points' => 500,
            'value' => $service->activeAdjustmentForCart($tenant->id, 9001),
        ], $service->cartRedemptionSummary($tenant->id, 9001));
        $this->assertNull($service->cartRedemptionSummary($tenant->id + 1, 9001));
        $this->travelTo($reservation->expires_at->copy()->addSecond());
        $this->assertNull($service->cartRedemptionSummary($tenant->id, 9001));
    }

    public function test_reserve_is_idempotent_on_same_key(): void
    {
        [$tenant, , , , $user] = $this->loyaltyFixture(accountBalance: 1000);
        $service = app(LoyaltyCheckoutInterface::class);

        $preview = $service->preview($tenant->id, $user->id, 1, 1, 300, '300.00');
        $first = $service->reserve($tenant->id, $user->id, 9002, 1, 300, '300.00', 'cart:9002:1', $preview->policyChecksum);
        $second = $service->reserve($tenant->id, $user->id, 9002, 1, 300, '300.00', 'cart:9002:1', $preview->policyChecksum);

        $this->assertSame($first->reservationPublicId, $second->reservationPublicId);
        $this->assertTrue($second->wasReplay);

        $count = LoyaltyRedemptionReservation::query()
            ->where('tenant_id', $tenant->id)->count();
        $this->assertSame(1, $count);
    }

    public function test_consume_flips_to_consumed_and_debits_once(): void
    {
        [$tenant, , , , $user, $account] = $this->loyaltyFixture(accountBalance: 800);
        $service = app(LoyaltyCheckoutInterface::class);

        $preview = $service->preview($tenant->id, $user->id, 1, 1, 800, '800.00');
        $service->reserve($tenant->id, $user->id, 9003, 1, 800, '800.00', 'cart:9003:1', $preview->policyChecksum);
        $service->attachOrder($tenant->id, 9003, 9003);

        $first = $service->consume($tenant->id, orderId: 9003, idempotencyKey: 'order:9003');
        $this->assertSame(800, $first->points);

        // Replay consume → no duplicate debit.
        $second = $service->consume($tenant->id, 9003, 'order:9003');
        $this->assertTrue($second->wasReplay);

        $account->refresh();
        $this->assertSame(0, (int) $account->points_balance);
        $this->assertSame(0, (int) $account->reserved_points);

        $txCount = LoyaltyTransaction::query()
            ->where('loyalty_account_id', $account->id)
            ->where('type', LoyaltyTransactionType::REDEMPTION_DEBIT->value)
            ->count();
        $this->assertSame(1, $txCount);
    }

    public function test_release_restores_reserved_points(): void
    {
        [$tenant, , , , $user, $account] = $this->loyaltyFixture(accountBalance: 500);
        $service = app(LoyaltyCheckoutInterface::class);

        $preview = $service->preview($tenant->id, $user->id, 1, 1, 500, '500.00');
        $service->reserve($tenant->id, $user->id, 9004, 1, 500, '500.00', 'cart:9004:1', $preview->policyChecksum);

        $service->releaseCart($tenant->id, 9004, 'cart:9004:release');

        $account->refresh();
        $this->assertSame(0, (int) $account->reserved_points);
        $this->assertSame(500, (int) $account->points_balance);

        $reservation = LoyaltyRedemptionReservation::query()
            ->where('tenant_id', $tenant->id)->first();
        $this->assertSame(LoyaltyReservationStatus::RELEASED, $reservation->status);
    }

    public function test_release_cannot_free_a_lot_owned_by_another_account(): void
    {
        [$tenant, $currency, , , $user, $account] = $this->loyaltyFixture(accountBalance: 500);
        [, , , , , $other] = $this->loyaltyFixture(accountBalance: 200);
        $checkout = app(LoyaltyCheckoutInterface::class);
        $preview = $checkout->preview($tenant->id, $user->id, 1, $currency->id, 100, '10.00');
        $checkout->reserve($tenant->id, $user->id, 9011, $currency->id, 100, '10.00', 'cart:9011', $preview->policyChecksum);
        $lot = LoyaltyPointLot::where('tenant_id', $tenant->id)->sole();
        DB::table($lot->getTable())->where('id', $lot->id)->update(['loyalty_account_id' => $other->id]);

        try {
            $checkout->releaseCart($tenant->id, 9011, 'cart:9011:release');
            self::fail('An unrelated lot must not be released.');
        } catch (LoyaltyStateConflictException) {
            self::assertSame(100, (int) $lot->refresh()->reserved_points);
            self::assertSame(100, (int) $account->refresh()->reserved_points);
            self::assertSame(LoyaltyReservationStatus::ACTIVE, LoyaltyRedemptionReservation::where('tenant_id', $tenant->id)->sole()->status);
        }
    }

    public function test_rejected_reservation_transition_rolls_back_lot_release(): void
    {
        [$tenant, $currency, , , $user, $account] = $this->loyaltyFixture(accountBalance: 500);
        $checkout = app(LoyaltyCheckoutInterface::class);
        $preview = $checkout->preview($tenant->id, $user->id, 1, $currency->id, 100, '10.00');
        $checkout->reserve($tenant->id, $user->id, 9012, $currency->id, 100, '10.00', 'cart:9012', $preview->policyChecksum);
        LoyaltyRedemptionReservation::updating(static fn () => false);
        try {
            $checkout->releaseCart($tenant->id, 9012, 'cart:9012:release');
            self::fail('A rejected hold transition must abort the release.');
        } catch (\RuntimeException $error) {
            self::assertSame('Loyalty record could not be persisted.', $error->getMessage());
            self::assertSame(100, (int) LoyaltyPointLot::where('tenant_id', $tenant->id)->sole()->reserved_points);
            self::assertSame(100, (int) $account->refresh()->reserved_points);
            self::assertSame(LoyaltyReservationStatus::ACTIVE, LoyaltyRedemptionReservation::where('tenant_id', $tenant->id)->sole()->status);
        }
    }
}
