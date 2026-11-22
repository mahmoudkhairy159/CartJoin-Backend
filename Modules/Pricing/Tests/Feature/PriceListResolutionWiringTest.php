<?php

declare(strict_types=1);

namespace Modules\Pricing\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\PriceList\App\Enums\PriceListAudience;
use Modules\Pricing\App\Contracts\PriceResolverInterface;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Product\App\Enums\ProductStatus;
use Tests\TestCase;

/**
 * Feature 074 — confirms the BasePriceStage → PriceListResolver wiring now
 * resolves group-scoped overrides end-to-end (REQ-074-001/002/003). Before
 * 074 the lookup raised an SQL error (currency column did not exist) and the
 * user group was always null, so price-list overrides never applied.
 *
 * This is a regression guard for the 5-stage pipeline: price-list resolution
 * is stage 2's first candidate, and must not disturb the other stages when no
 * list matches.
 *
 * Fixtures use raw DB::table() inserts with hardcoded ids, matching the rest
 * of the Pricing suite (FKs disabled in test env).
 */
class PriceListResolutionWiringTest extends TestCase
{
    use RefreshDatabase;

    private int $tenantId = 940;

    private int $variantId = 940;

    private int $currencyId = 940;

    private int $groupId = 940;

    private int $memberUserId = 940;

    public function test_member_resolves_price_list_override_through_pipeline(): void
    {
        $this->seedFixtures('8.00', 10);

        $ctx = new PriceContext(
            tenantId: $this->tenantId,
            userId: $this->memberUserId,
            quantity: 10,
            currency: 'USD',
            evaluatedAt: now(),
        );

        $quote = $this->app->make(PriceResolverInterface::class)->forDisplay($ctx, $this->variantId);

        $this->assertSame('8.00', $quote->snapshot()['unit_price']);
        $this->assertSame('80.00', $quote->base->amount);
        $this->assertSame('80.00', $quote->gross->amount);
        $this->assertSame('price_list', $quote->source['base']['rule'] ?? null);
    }

    public function test_non_member_falls_through_to_variant_price(): void
    {
        $this->seedFixtures('8.00', 10);

        $ctx = new PriceContext(
            tenantId: $this->tenantId,
            userId: 99999, // not in the group
            quantity: 10,
            currency: 'USD',
            evaluatedAt: now(),
        );

        $quote = $this->app->make(PriceResolverInterface::class)->forDisplay($ctx, $this->variantId);

        $this->assertSame('100.00', $quote->snapshot()['unit_price']);
        $this->assertSame('1000.00', $quote->base->amount);
        $this->assertSame('variant.price', $quote->source['base']['rule'] ?? null);
    }

    public function test_below_min_quantity_falls_through_to_variant_price(): void
    {
        $this->seedFixtures('8.00', 10);

        $ctx = new PriceContext(
            tenantId: $this->tenantId,
            userId: $this->memberUserId,
            quantity: 5, // below threshold
            currency: 'USD',
            evaluatedAt: now(),
        );

        $quote = $this->app->make(PriceResolverInterface::class)->forDisplay($ctx, $this->variantId);

        $this->assertSame('100.00', $quote->snapshot()['unit_price']);
        $this->assertSame('500.00', $quote->base->amount);
        $this->assertSame('variant.price', $quote->source['base']['rule'] ?? null);
    }

    private function seedFixtures(string $overridePrice, int $minQuantity): void
    {
        Cache::flush();

        DB::table('tenants')->insert([
            'id' => $this->tenantId, 'code' => 'TEN-WIRE', 'type' => 1, 'is_active' => 1,
            'email' => 'wire@test.local', 'phone' => '+10000000940',
        ]);
        DB::table('currencies')->insert([
            'id' => $this->currencyId, 'code' => 'USD', 'symbol' => '$', 'exchange_rate' => 1, 'is_active' => 1,
        ]);
        DB::table('user_groups')->insert([
            'id' => $this->groupId, 'tenant_id' => $this->tenantId, 'name' => 'W', 'is_default' => 0,
        ]);
        DB::table('users')->insert(['id' => $this->memberUserId, 'tenant_id' => $this->tenantId, 'username' => 'wiring-buyer']);
        DB::table('tenant_customers')->insert(['tenant_id' => $this->tenantId, 'user_id' => $this->memberUserId]);
        DB::table('user_group_members')->insert([
            'user_group_id' => $this->groupId, 'user_id' => $this->memberUserId,
            'tenant_customer_id' => DB::table('tenant_customers')->where('tenant_id', $this->tenantId)
                ->where('user_id', $this->memberUserId)->value('id'),
        ]);
        DB::table('price_lists')->insert([
            'id' => 940, 'tenant_id' => $this->tenantId, 'user_group_id' => $this->groupId,
            'audience_type' => PriceListAudience::CUSTOMER_GROUP->value,
            'name' => 'PL', 'currency_id' => $this->currencyId, 'is_active' => 1,
            'valid_from' => now()->subDay()->toDateString(), 'valid_to' => now()->addWeek()->toDateString(),
        ]);
        DB::table('price_list_items')->insert([
            'id' => 940, 'price_list_id' => 940, 'variant_id' => $this->variantId,
            'price' => $overridePrice, 'min_quantity' => $minQuantity,
        ]);
        DB::table('products')->insert([
            'id' => $this->tenantId, 'tenant_id' => $this->tenantId,
            'status' => ProductStatus::ACTIVE->value, 'published_at' => now()->subDay(),
        ]);
        DB::table('product_variants')->insert([
            'id' => $this->variantId, 'product_id' => $this->tenantId, 'tenant_id' => $this->tenantId,
            'sku' => 'WIRE-TEST', 'price' => 100.00, 'is_active' => 1, 'sort_order' => 0,
        ]);
    }
}
