<?php

declare(strict_types=1);

namespace Modules\Pricing\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Cart\App\Contracts\CartQuoteInterface;
use Modules\Cart\App\Models\Cart;
use Modules\PriceList\App\Enums\PriceListAudience;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

class BuyerDisplayQuoteTest extends TestCase
{
    use RefreshDatabase;

    private const BATCH_ENDPOINT = '/api/user/v1/price-quotes/display';

    protected function setUp(): void
    {
        parent::setUp();

        config(['tenancy.enabled' => true, 'cart.default_currency' => 'USD']);
    }

    public function test_member_display_quote_matches_cart_in_its_existing_payable_currency(): void
    {
        $tenant = Tenant::factory()->create();
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $variant = $this->variant((int) $tenant->id, 'OPTION-1');
        $usd = $this->currency('USD', '1.000000');
        $eur = $this->currency('EUR', '0.800000');
        $this->groupPrices((int) $tenant->id, (int) $buyer->id, $eur, [$variant], '42.50', 3);
        $cart = Cart::create([
            'tenant_id' => $tenant->id,
            'user_id' => $buyer->id,
            'currency_id' => $eur,
            'expires_at' => now()->addDay(),
        ]);
        $item = $cart->items()->create(['tenant_id' => $tenant->id, 'variant_id' => $variant, 'quantity' => 3]);

        $quoted = $this->actingAs($buyer, 'user-api')->getJson(
            $this->endpoint($variant).'?mode=display&quantity=3&currency_id='.$usd,
            $this->tenantHeader($tenant),
        )->assertOk()
            ->assertJsonPath('data.payable_unit_amount', '42.50')
            ->assertJsonPath('data.payable_currency', 'EUR')
            ->assertJsonPath('data.display_unit_amount', '53.13')
            ->assertJsonPath('data.display_currency', 'USD')
            ->assertJsonMissingPath('data.source');

        $cartQuote = app(CartQuoteInterface::class)->priceLines($cart)[(int) $item->id]['quote'];
        $this->assertSame($quoted->json('data.payable_unit_amount'), bcdiv($cartQuote->gross->amount, '3', 2));
        $this->assertSame($quoted->json('data.payable_currency'), $cartQuote->currency);
        $this->assertDatabaseCount('carts', 1);

        $this->getJson($this->endpoint($variant).'?mode=display&quantity=2', $this->tenantHeader($tenant))
            ->assertOk()
            ->assertJsonPath('data.payable_unit_amount', '80.00')
            ->assertJsonPath('data.display_unit_amount', null);
    }

    public function test_eligibility_is_private_fresh_and_uses_clear_batch_omissions(): void
    {
        $tenant = Tenant::factory()->create();
        $anotherTenant = Tenant::factory()->create();
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $variantA = $this->variant((int) $tenant->id, 'OPTION-1');
        $variantB = $this->variant((int) $tenant->id, 'OPTION-2');
        $foreign = $this->variant((int) $anotherTenant->id, 'FOREIGN');
        $usd = $this->currency('USD', '1.000000');
        $groupId = $this->groupPrices((int) $tenant->id, (int) $buyer->id, $usd, [$variantA, $variantB], '61.00', 1);
        config(['pricelist.priority_tenants' => (string) $tenant->id]);
        $headers = $this->tenantHeader($tenant);

        $guest = $this->postJson(self::BATCH_ENDPOINT, ['variant_ids' => [$variantA, $foreign, $variantB]], $headers)
            ->assertOk()
            ->assertJsonCount(2, 'data.quotes')
            ->assertJsonPath('data.quotes.0.variant_id', $variantA)
            ->assertJsonPath('data.quotes.0.payable_unit_amount', '100.00')
            ->assertJsonPath('data.quotes.1.variant_id', $variantB);

        $this->actingAs($buyer, 'user-api');
        $member = $this->postJson(self::BATCH_ENDPOINT, ['variant_ids' => [$variantA, $variantB]], $headers)
            ->assertOk()
            ->assertJsonPath('data.quotes.0.payable_unit_amount', '61.00')
            ->assertJsonPath('data.quotes.1.payable_unit_amount', '61.00')
            ->assertJsonMissingPath('data.quotes.0.source')
            ->assertJsonMissingPath('data.quotes.0.price_list_id')
            ->assertJsonMissingPath('data.quotes.0.user_group_id');
        $this->assertSame($member->json('data.quotes.0.evaluated_at'), $member->json('data.quotes.1.evaluated_at'));
        foreach ([$guest, $member] as $response) {
            $this->assertTrue($response->headers->hasCacheControlDirective('private'));
            $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        }

        $legacy = $this->getJson($this->endpoint($variantA), $headers)->assertOk()
            ->assertJsonPath('data.base', '61.00')
            ->assertJsonPath('data.gross', '61.00')
            ->assertJsonMissingPath('data.source.base.price_list_id')
            ->assertJsonMissingPath('data.price_list_snapshot');
        $this->assertTrue($legacy->headers->hasCacheControlDirective('no-store'));

        DB::table('user_group_members')->where('user_group_id', $groupId)->where('user_id', $buyer->id)->delete();
        $this->getJson($this->endpoint($variantA).'?mode=display', $headers)
            ->assertOk()->assertJsonPath('data.payable_unit_amount', '100.00');
        $this->getJson($this->endpoint($foreign).'?mode=display', $headers)->assertNotFound();
        $this->assertDatabaseCount('carts', 0);
    }

    public function test_batch_rejects_claimed_identity_duplicates_and_unbounded_requests(): void
    {
        $tenant = Tenant::factory()->create();
        $headers = $this->tenantHeader($tenant);

        $this->postJson(self::BATCH_ENDPOINT, ['variant_ids' => [4], 'buyer_id' => 901, 'audience_type' => 2], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors(['buyer_id', 'audience_type']);
        $this->postJson(self::BATCH_ENDPOINT, ['variant_ids' => [4, 4]], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors(['variant_ids.0', 'variant_ids.1']);
        $this->postJson(self::BATCH_ENDPOINT, ['variant_ids' => range(1, 51)], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors(['variant_ids']);
    }

    public function test_unavailable_display_rate_keeps_the_payable_amount(): void
    {
        $tenant = Tenant::factory()->create();
        $variant = $this->variant((int) $tenant->id, 'OPTION-1');
        $this->currency('USD', '1.000000');
        $unavailable = $this->currency('EUR', '0.000000');

        $this->getJson($this->endpoint($variant).'?mode=display&currency_id='.$unavailable, $this->tenantHeader($tenant))
            ->assertOk()
            ->assertJsonPath('data.payable_unit_amount', '100.00')
            ->assertJsonPath('data.payable_currency', 'USD')
            ->assertJsonPath('data.display_unit_amount', null)
            ->assertJsonPath('data.display_currency', null);
    }

    public function test_existing_cart_with_an_inactive_currency_uses_the_cart_fallback(): void
    {
        $tenant = Tenant::factory()->create();
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $variant = $this->variant((int) $tenant->id, 'OPTION-1');
        $eur = $this->currency('EUR', '0.800000');
        $this->currency('GBP', '0.900000');
        $cart = Cart::create(['tenant_id' => $tenant->id, 'user_id' => $buyer->id, 'currency_id' => $eur]);
        $item = $cart->items()->create(['tenant_id' => $tenant->id, 'variant_id' => $variant, 'quantity' => 1]);
        DB::table('currencies')->where('id', $eur)->update(['is_active' => 0]);

        $quote = $this->actingAs($buyer, 'user-api')->getJson(
            $this->endpoint($variant).'?mode=display',
            $this->tenantHeader($tenant),
        )->assertOk()->assertJsonPath('data.payable_currency', 'USD');

        $cartQuote = app(CartQuoteInterface::class)->priceLines($cart)[(int) $item->id]['quote'];
        $this->assertSame($quote->json('data.payable_currency'), $cartQuote->currency);
        $this->assertSame($quote->json('data.payable_unit_amount'), $cartQuote->gross->amount);
    }

    public function test_legacy_preview_still_accepts_active_zero_price_variant_of_published_product(): void
    {
        $tenant = Tenant::factory()->create();
        $positivePriceVariant = $this->variant((int) $tenant->id, 'OPTION-1');
        $productId = DB::table('product_variants')->where('id', $positivePriceVariant)->value('product_id');
        $zeroPriceVariant = (int) DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'tenant_id' => $tenant->id,
            'sku' => 'OPTION-2',
            'price' => '0.00',
            'is_active' => 1,
        ]);

        $this->getJson($this->endpoint($zeroPriceVariant), $this->tenantHeader($tenant))
            ->assertOk()->assertJsonPath('data.gross', '0.00');
        $this->getJson($this->endpoint($zeroPriceVariant).'?mode=display', $this->tenantHeader($tenant))->assertNotFound();

        $listId = DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenant->id,
            'audience_type' => PriceListAudience::TENANT_WIDE->value,
            'name' => 'Public fixed price',
            'currency_id' => $this->currency('USD', '1.000000'),
            'is_active' => 1,
        ]);
        DB::table('price_list_items')->insert([
            'price_list_id' => $listId, 'variant_id' => $zeroPriceVariant, 'price' => '3.50', 'min_quantity' => 1,
        ]);

        $this->getJson($this->endpoint($zeroPriceVariant), $this->tenantHeader($tenant))
            ->assertOk()->assertJsonPath('data.gross', '3.50');
    }

    public function test_only_eligible_buyers_see_published_quantity_breaks_and_the_cart_uses_the_same_break(): void
    {
        $tenant = Tenant::factory()->create();
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $variant = $this->variant((int) $tenant->id, 'TIERED');
        $usd = $this->currency('USD', '1.000000');
        $group = $this->groupPrices((int) $tenant->id, (int) $buyer->id, $usd, [$variant], '61.00', 1);
        $list = DB::table('price_lists')->where('user_group_id', $group)->value('id');
        $activeAt = now('UTC')->subMinute()->format('Y-m-d H:i:s.u');
        $version = DB::table('price_list_versions')->insertGetId([
            'tenant_id' => $tenant->id, 'price_list_id' => $list, 'name' => 'Wholesale',
            'audience_type' => PriceListAudience::CUSTOMER_GROUP->value, 'user_group_id' => $group,
            'currency_id' => $usd, 'revision' => 2, 'is_active' => 1,
            'activates_at' => $activeAt, 'published_at' => $activeAt,
        ]);
        DB::table('price_list_version_items')->insert([
            ['price_list_version_id' => $version, 'variant_id' => $variant, 'min_quantity' => 6, 'price' => '75.00'],
            ['price_list_version_id' => $version, 'variant_id' => $variant, 'min_quantity' => 12, 'price' => '60.00'],
        ]);
        $url = $this->endpoint($variant).'?mode=display';
        $headers = $this->tenantHeader($tenant);

        $this->getJson($url, $headers)->assertOk()->assertJsonPath('data.quantity_breaks', []);
        $this->actingAs($buyer, 'user-api')->getJson($url, $headers)->assertOk()
            ->assertJsonPath('data.payable_unit_amount', '100.00')
            ->assertJsonPath('data.quantity_breaks.0', ['min_quantity' => 6, 'payable_unit_amount' => '75.00', 'display_unit_amount' => null])
            ->assertJsonPath('data.quantity_breaks.1', ['min_quantity' => 12, 'payable_unit_amount' => '60.00', 'display_unit_amount' => null]);
        $display = $this->getJson($url.'&quantity=12', $headers)->assertOk()
            ->assertJsonPath('data.payable_unit_amount', '60.00');

        $cart = Cart::create([
            'tenant_id' => $tenant->id, 'user_id' => $buyer->id, 'currency_id' => $usd, 'expires_at' => now()->addDay(),
        ]);
        $item = $cart->items()->create(['tenant_id' => $tenant->id, 'variant_id' => $variant, 'quantity' => 12]);
        $cartLine = app(CartQuoteInterface::class)->priceLines($cart)[(int) $item->id]['quote'];
        $this->assertSame($display->json('data.payable_unit_amount'), bcdiv($cartLine->gross->amount, '12', 2));
        $this->assertSame($version, $cartLine->priceListSnapshot()['price_list_version_id']);
    }

    private function endpoint(int $variantId): string
    {
        return "/api/user/v1/products/{$variantId}/price-quote";
    }

    private function tenantHeader(Tenant $tenant): array
    {
        return ['X-Tenant-ID' => (string) $tenant->id];
    }

    private function currency(string $code, string $rate): int
    {
        return (int) DB::table('currencies')->insertGetId([
            'code' => $code,
            'symbol' => $code,
            'exchange_rate' => $rate,
            'is_active' => 1,
        ]);
    }

    private function variant(int $tenantId, string $sku): int
    {
        $product = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'status' => ProductStatus::ACTIVE->value,
            'published_at' => now()->subMinute(),
        ]);

        return (int) DB::table('product_variants')->insertGetId([
            'product_id' => $product,
            'tenant_id' => $tenantId,
            'sku' => $sku,
            'price' => '100.00',
            'is_active' => 1,
        ]);
    }

    private function groupPrices(int $tenantId, int $buyerId, int $currencyId, array $variants, string $price, int $threshold): int
    {
        $group = DB::table('user_groups')->insertGetId(['tenant_id' => $tenantId, 'name' => 'Group prices']);
        DB::table('user_group_members')->insert([
            'user_group_id' => $group,
            'user_id' => $buyerId,
            'tenant_customer_id' => DB::table('tenant_customers')->where('tenant_id', $tenantId)->where('user_id', $buyerId)->value('id'),
        ]);
        $list = DB::table('price_lists')->insertGetId([
            'tenant_id' => $tenantId,
            'user_group_id' => $group,
            'audience_type' => PriceListAudience::CUSTOMER_GROUP->value,
            'name' => 'Group price list',
            'currency_id' => $currencyId,
            'is_active' => 1,
        ]);
        foreach ($variants as $variant) {
            DB::table('price_list_items')->insert([
                'price_list_id' => $list,
                'variant_id' => $variant,
                'price' => $price,
                'min_quantity' => $threshold,
            ]);
        }

        return (int) $group;
    }
}
