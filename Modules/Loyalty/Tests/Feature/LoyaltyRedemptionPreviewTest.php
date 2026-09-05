<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;
use Modules\Loyalty\App\Models\LoyaltyTransaction;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

/**
 * Preview is side-effect-free: no ledger/reservation/lot rows are created.
 * Validates ownership, currency, status, minimum, cap, and checksum.
 */
final class LoyaltyRedemptionPreviewTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    public function test_preview_creates_no_side_effects(): void
    {
        [$tenant, , , , $user] = $this->loyaltyFixture(accountBalance: 1000);
        $service = app(LoyaltyCheckoutInterface::class);

        $beforeTx = LoyaltyTransaction::count();
        $beforeLots = LoyaltyPointLot::count();
        $beforeRes = LoyaltyRedemptionReservation::count();

        $result = $service->preview($tenant->id, $user->id, 1, 1, 500, '500.00');

        $this->assertSame(500, $result->applicablePoints);
        // Fixture values a point at 1/100: 500 points = 5.00 off a 500.00 cart.
        $this->assertSame('495.00', $result->payableRemainder);
        $this->assertNotEmpty($result->policyChecksum);

        $this->assertSame($beforeTx, LoyaltyTransaction::count());
        $this->assertSame($beforeLots, LoyaltyPointLot::count());
        $this->assertSame($beforeRes, LoyaltyRedemptionReservation::count());
    }

    public function test_preview_caps_at_available_balance(): void
    {
        [$tenant, , , , $user] = $this->loyaltyFixture(accountBalance: 300);

        $service = app(LoyaltyCheckoutInterface::class);
        $result = $service->preview($tenant->id, $user->id, 1, 1, 1000, '1000.00');

        // Cannot reserve more than available.
        $this->assertLessThanOrEqual(300, $result->applicablePoints);
    }
}
