<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Loyalty\App\Enums\LoyaltyReservationStatus;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

/**
 * Concurrency invariants. SQLite cannot reproduce MySQL row-lock semantics,
 * so this class validates the deterministic service-level invariants
 * (idempotency, terminal-state exclusivity, projection reconciliation).
 * The true MySQL concurrent-reservation scenario lives in quickstart.md §3
 * and runs against a MySQL-backed integration env only.
 */
final class LoyaltyReservationConcurrencyTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    public function test_two_reservations_cannot_exceed_availability_in_sequence(): void
    {
        [$tenant, , , , $user, $account] = $this->loyaltyFixture(accountBalance: 1000);
        $service = app(LoyaltyCheckoutInterface::class);

        $preview1 = $service->preview($tenant->id, $user->id, 1, 1, 800, '800.00');
        $service->reserve($tenant->id, $user->id, 9100, 1, 800, '800.00', 'cart:9100:1', $preview1->policyChecksum);

        $account->refresh();
        // Only 200 remain available; a second 800-point request must be capped.
        $this->assertSame(200, $account->availablePoints());

        $preview2 = $service->preview($tenant->id, $user->id, 1, 1, 800, '800.00');
        $this->assertLessThanOrEqual(200, $preview2->applicablePoints);
    }

    public function test_expiry_vs_confirmation_produces_one_terminal_outcome(): void
    {
        [$tenant, , , , $user] = $this->loyaltyFixture(accountBalance: 500);
        $service = app(LoyaltyCheckoutInterface::class);

        $preview = $service->preview($tenant->id, $user->id, 1, 1, 500, '500.00');
        $service->reserve($tenant->id, $user->id, 9101, 1, 500, '500.00', 'cart:9101:1', $preview->policyChecksum);

        // Manually expire the reservation, then attempt consume — consume must
        // observe the terminal expired state and not double-transition.
        LoyaltyRedemptionReservation::query()
            ->where('tenant_id', $tenant->id)
            ->update(['status' => LoyaltyReservationStatus::EXPIRED->value, 'expired_at' => now()]);

        $result = $service->consume($tenant->id, 9101, 'order:9101');
        // No new debit posted because the reservation was already terminal.
        $this->assertSame(0, $result->points);
    }

    public function test_an_unswept_expired_order_reservation_cannot_be_consumed(): void
    {
        [$tenant, , , , $user, $account] = $this->loyaltyFixture(accountBalance: 500);
        $service = app(LoyaltyCheckoutInterface::class);
        $preview = $service->preview($tenant->id, $user->id, 1, 1, 500, '500.00');
        $service->reserve($tenant->id, $user->id, 9111, 1, 500, '500.00', 'cart:9111:1', $preview->policyChecksum);
        $service->attachOrder($tenant->id, 9111, 9111);
        LoyaltyRedemptionReservation::where('tenant_id', $tenant->id)->where('order_id', 9111)
            ->update(['expires_at' => now()->subSecond()]);
        try {
            $service->consume($tenant->id, 9111, 'order:9111');
            self::fail('Expected expiry conflict');
        } catch (LoyaltyStateConflictException) {
        }
        self::assertSame(500, $account->fresh()->points_balance);
        self::assertSame(500, $account->fresh()->reserved_points);
    }
}
