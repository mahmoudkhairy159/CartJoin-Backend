<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Loyalty\App\Enums\LoyaltyLotStatus;
use Modules\Loyalty\App\Services\LoyaltyExpiryService;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

/**
 * Lot expiry: reserved points protected; only unreserved portion expires. US6.
 */
final class LoyaltyExpiryTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    public function test_reserved_points_are_protected_from_expiry(): void
    {
        [$tenant, , , , , $account] = $this->loyaltyFixture(accountBalance: 100);

        $lot = \Modules\Loyalty\App\Models\LoyaltyPointLot::query()
            ->where('loyalty_account_id', $account->id)
            ->firstOrFail();
        $lot->update(['reserved_points' => 40, 'expires_at' => now()->subDay()]);
        $account->update(['reserved_points' => 40]);

        $service = app(LoyaltyExpiryService::class);
        $service->expireDueLots($tenant->id, $account->id);

        $lot->refresh();
        // 40 reserved must remain; 60 unreserved expired.
        $this->assertSame(40, (int) $lot->remaining_points);
        $this->assertSame(40, (int) $lot->reserved_points);
    }
}
