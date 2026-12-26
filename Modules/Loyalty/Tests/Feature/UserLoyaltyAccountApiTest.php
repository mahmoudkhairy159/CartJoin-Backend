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

    public function test_transaction_query_validates_after_auth_and_filters_only_the_customers_history(): void
    {
        [$tenant, , , , $user, $account] = $this->loyaltyFixture(accountBalance: 0);
        $url = '/api/user/v1/loyalty/transactions';
        $this->withHeader('X-Tenant-ID', (string) $tenant->id);
        $this->getJson($url.'?type[]=7')->assertUnauthorized();
        $this->actingAs($user, 'user-api');
        $this->getJson($url.'?type[]=7&from=never&to[]=2026-01-02&page=0&per_page=-1')
            ->assertUnprocessable()->assertJsonValidationErrors(['type', 'from', 'to', 'page', 'per_page']);
        $this->getJson($url.'?type=999&from=2026-01-03&to=2026-01-02')
            ->assertUnprocessable()->assertJsonValidationErrors(['type', 'to']);

        foreach ([7, 8] as $type) {
            LoyaltyTransaction::query()->create([
                'tenant_id' => $tenant->id, 'public_id' => (string) Str::uuid(),
                'loyalty_account_id' => $account->id, 'program_version_id' => null,
                'type' => $type, 'points' => 100, 'balance_before' => 0, 'balance_after' => 100,
                'idempotency_key' => 'history:'.$type, 'source_event_key' => 'history:source:'.$type,
                'effective_at' => '2026-01-02 15:35:00',
            ]);
        }
        $this->getJson($url.'?user_id=999&tenantId=999&from=2026-01-02&to=2026-01-02&type=7&perPage=20')
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.type_id', 7)
            ->assertJsonPath('data.pagination.per_page', 20)->assertJsonPath('data.pagination.from', 1)->assertJsonPath('data.pagination.to', 1);
        $this->getJson($url.'?to=2026-01-02%2015:34:59')->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->getJson($url.'?page=2&perPage=1')->assertOk()
            ->assertJsonPath('data.pagination.current_page', 2)->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.pagination.per_page', 1)->assertJsonPath('data.pagination.from', 2)->assertJsonPath('data.pagination.to', 2);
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
