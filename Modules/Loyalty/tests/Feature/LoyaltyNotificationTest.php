<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Loyalty\App\Models\LoyaltyNotificationDelivery;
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

        // Seed a lot expiring soon.
        \Modules\Loyalty\App\Models\LoyaltyPointLot::query()->create([
            'tenant_id' => $tenant->id, 'public_id' => (string) \Illuminate\Support\Str::uuid(),
            'loyalty_account_id' => $account->id, 'source_transaction_id' => 1,
            'original_points' => 100, 'remaining_points' => 100, 'reserved_points' => 0,
            'earned_at' => now(), 'expires_at' => now()->addDays(3),
            'status' => 1, 'lock_version' => 0,
        ]);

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
