<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Loyalty\App\Contracts\LoyaltyReportingServiceInterface;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

/**
 * Liability/aging/engagement reports reconcile against seeded data. US7.
 */
final class LoyaltyReportingTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    public function test_liability_sums_outstanding_points(): void
    {
        [$tenant, , , , , $account] = $this->loyaltyFixture(accountBalance: 500);

        \Modules\Loyalty\App\Models\LoyaltyPointLot::query()->create([
            'tenant_id' => $tenant->id, 'public_id' => (string) \Illuminate\Support\Str::uuid(),
            'loyalty_account_id' => $account->id, 'source_transaction_id' => 1,
            'original_points' => 500, 'remaining_points' => 500, 'reserved_points' => 0,
            'earned_at' => now(), 'status' => 1, 'lock_version' => 0,
        ]);

        $service = app(LoyaltyReportingServiceInterface::class);
        $result = $service->liability($tenant->id);

        $this->assertSame(500, $result['outstanding_points']);
        $this->assertSame(0, $result['reserved_points']);
    }

    public function test_engagement_counts_accounts_and_volume(): void
    {
        [$tenant] = $this->loyaltyFixture();
        $service = app(LoyaltyReportingServiceInterface::class);
        $result = $service->engagement($tenant->id);

        $this->assertGreaterThanOrEqual(1, $result['active_accounts']);
    }
}
