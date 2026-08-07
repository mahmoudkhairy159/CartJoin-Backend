<?php

declare(strict_types=1);

namespace Modules\PriceList\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\PriceList\App\Contracts\PriceListResolverInterface;
use Tests\TestCase;

/**
 * REQ-074-001/002/003/004 — verifies the three defects the 036-pricing-audit
 * documented for a follow-up spec are closed:
 *   1. Currency resolution (`currency_id` resolved from `currencies.code`,
 *      not the non-existent `currency` column).
 *   2. User→group resolution (groups resolved internally from `$userId`; the
 *      always-null `userGroupId` gap is gone).
 *   3. `min_quantity` gating.
 *   4. Expiry drops out immediately (validity window checked at resolution).
 *
 * Fixtures use raw DB::table() inserts with hardcoded ids, matching the rest
 * of the Pricing suite (foreign keys are disabled in the test env).
 */
class PriceListResolverTest extends TestCase
{
    use RefreshDatabase;

    private int $tenantId = 740;

    private int $variantId = 740;

    private int $currencyId = 740;

    private int $groupId = 740;

    private int $memberUserId = 741;

    private int $otherUserId = 742;

    private int $listId = 740;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('tenants')->insert([
            'id' => $this->tenantId,
            'code' => 'TEN-PL',
            'type' => 1,
            'is_active' => 1,
            'email' => 'pl@test.local',
            'phone' => '+10000000740',
        ]);

        DB::table('currencies')->insert([
            'id' => $this->currencyId,
            'code' => 'USD',
            'symbol' => '$',
            'exchange_rate' => 1.000000,
            'is_active' => 1,
        ]);

        DB::table('currencies')->insert([
            'id' => $this->currencyId + 1,
            'code' => 'EUR',
            'symbol' => '€',
            'exchange_rate' => 0.900000,
            'is_active' => 1,
        ]);

        DB::table('user_groups')->insert([
            'id' => $this->groupId,
            'tenant_id' => $this->tenantId,
            'name' => 'Wholesale',
            'description' => 'Wholesale customers',
            'is_default' => 0,
        ]);

        // Member is in the group; other user is not.
        DB::table('user_group_members')->insert([
            ['user_group_id' => $this->groupId, 'user_id' => $this->memberUserId],
        ]);

        DB::table('price_lists')->insert([
            'id' => $this->listId,
            'tenant_id' => $this->tenantId,
            'user_group_id' => $this->groupId,
            'name' => 'Wholesale Prices',
            'currency_id' => $this->currencyId,
            'is_active' => 1,
            'valid_from' => now()->subDay()->toDateString(),
            'valid_to' => now()->addWeek()->toDateString(),
        ]);

        DB::table('price_list_items')->insert([
            'id' => 740,
            'price_list_id' => $this->listId,
            'variant_id' => $this->variantId,
            'price' => 8.00,
            'min_quantity' => 10,
        ]);
    }

    private function resolve(?int $userId, int $quantity, string $currency = 'USD'): ?string
    {
        $result = $this->app->make(PriceListResolverInterface::class)->resolve(
            variantId: $this->variantId,
            tenantId: $this->tenantId,
            currency: $currency,
            userId: $userId,
            quantity: $quantity,
            evaluatedAt: now(),
        );

        return $result?->price;
    }

    public function test_member_below_min_quantity_returns_null(): void
    {
        // REQ-074-003: quantity 5 < min_quantity 10.
        $this->assertNull($this->resolve($this->memberUserId, 5));
    }

    public function test_member_at_min_quantity_returns_override(): void
    {
        // REQ-074-001/002/003: member, currency matches, qty meets threshold.
        $this->assertSame('8.00', $this->resolve($this->memberUserId, 10));
    }

    public function test_non_member_returns_null(): void
    {
        // REQ-074-002: user not in the group never sees the override.
        $this->assertNull($this->resolve($this->otherUserId, 10));
    }

    public function test_guest_returns_null_for_group_scoped_list(): void
    {
        // REQ-074-002: null userId resolves no group-scoped list.
        $this->assertNull($this->resolve(null, 10));
    }

    public function test_currency_mismatch_returns_null(): void
    {
        // REQ-074-001: the list is USD; an EUR context must not match.
        $this->assertNull($this->resolve($this->memberUserId, 10, 'EUR'));
    }

    public function test_expired_list_never_applies(): void
    {
        // REQ-074-004: move valid_to to yesterday and re-resolve.
        DB::table('price_lists')->where('id', $this->listId)->update([
            'valid_to' => now()->subDay()->toDateString(),
        ]);

        $this->assertNull($this->resolve($this->memberUserId, 10));
    }

    public function test_future_list_never_applies(): void
    {
        // REQ-074-004: valid_from in the future.
        DB::table('price_lists')->where('id', $this->listId)->update([
            'valid_from' => now()->addWeek()->toDateString(),
            'valid_to' => now()->addMonth()->toDateString(),
        ]);

        $this->assertNull($this->resolve($this->memberUserId, 10));
    }

    public function test_tenant_wide_list_applies_to_any_authenticated_user(): void
    {
        // REQ-074-002 edge case: NULL user_group_id = tenant-wide.
        DB::table('price_lists')->insert([
            'id' => $this->listId + 1,
            'tenant_id' => $this->tenantId,
            'user_group_id' => null,
            'name' => 'Tenant Wide',
            'currency_id' => $this->currencyId,
            'is_active' => 1,
            'valid_from' => null,
            'valid_to' => null,
        ]);
        DB::table('price_list_items')->insert([
            'id' => 741,
            'price_list_id' => $this->listId + 1,
            'variant_id' => $this->variantId,
            'price' => 9.50,
            'min_quantity' => 1,
        ]);

        // Non-member resolves the tenant-wide list (NULL threshold treated as 1).
        $this->assertSame('9.50', $this->resolve($this->otherUserId, 1));
    }

    public function test_cross_tenant_list_never_resolves(): void
    {
        // REQ-074 (Principle I): a list on a different tenant is invisible.
        $this->assertNull($this->app->make(PriceListResolverInterface::class)->resolve(
            variantId: $this->variantId,
            tenantId: 99999,
            currency: 'USD',
            userId: $this->memberUserId,
            quantity: 10,
            evaluatedAt: now(),
        ));
    }
}
