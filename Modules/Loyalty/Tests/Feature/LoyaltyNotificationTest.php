<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Loyalty\App\Models\LoyaltyNotificationDelivery;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Services\LoyaltyNotificationService;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

/**
 * Notification deduplication by tenant + source event + template. US6.
 */
final class LoyaltyNotificationTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    public function test_reminder_dispatch_is_deduplicated(): void
    {
        [$tenant, , , , , $account] = $this->loyaltyFixture(accountBalance: 100);

        LoyaltyPointLot::query()
            ->where('loyalty_account_id', $account->id)
            ->update(['expires_at' => now()->addDays(3)]);

        $service = app(LoyaltyNotificationService::class);
        $service->sendExpiryReminders($tenant->id);
        $firstCount = LoyaltyNotificationDelivery::count();

        // Replay — no duplicate deliveries.
        $service->sendExpiryReminders($tenant->id);
        $secondCount = LoyaltyNotificationDelivery::count();

        $this->assertSame($firstCount, $secondCount);
        $this->assertGreaterThan(0, $firstCount);
    }
}
