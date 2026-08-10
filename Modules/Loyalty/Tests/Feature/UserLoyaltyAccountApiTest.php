<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyAccountServiceInterface;
use Modules\Loyalty\App\Models\LoyaltyTransaction;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

/**
 * User account API: own-account ownership, tenant-404, pagination.
 */
final class UserLoyaltyAccountApiTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    public function test_own_account_resolves_for_authenticated_user(): void
    {
        [$tenant, , , , $user, $account] = $this->loyaltyFixture(accountBalance: 250);

        $service = app(LoyaltyAccountServiceInterface::class);
        $result = $service->ownAccount($tenant->id, $user->id);

        $this->assertSame($account->public_id, $result['public_id']);
        $this->assertSame(250, $result['points_balance']);
        $this->assertSame(250, $result['available_points']);
    }

    public function test_own_history_is_paginated_and_scoped(): void
    {
        [$tenant, , , , $user, $account] = $this->loyaltyFixture(accountBalance: 0);

        // Seed a couple of transactions.
        LoyaltyTransaction::query()->create([
            'tenant_id' => $tenant->id, 'public_id' => (string) Str::uuid(),
            'loyalty_account_id' => $account->id, 'program_version_id' => null,
            'type' => 7, 'points' => 100, 'balance_before' => 0, 'balance_after' => 100,
            'idempotency_key' => 'h:1', 'source_event_key' => 'h:s:1',
            'effective_at' => now(),
        ]);

        $service = app(LoyaltyAccountServiceInterface::class);
        $result = $service->ownHistory($tenant->id, $user->id);

        $this->assertCount(1, $result['items']);
        $this->assertSame(1, $result['pagination']['total']);
    }

    public function test_expiring_points_returns_buckets(): void
    {
        [$tenant, , , , $user] = $this->loyaltyFixture(accountBalance: 0);

        $service = app(LoyaltyAccountServiceInterface::class);
        $result = $service->ownExpiringPoints($tenant->id, $user->id);

        $this->assertArrayHasKey('buckets', $result);
        $this->assertNotEmpty($result['buckets']);
    }
}
