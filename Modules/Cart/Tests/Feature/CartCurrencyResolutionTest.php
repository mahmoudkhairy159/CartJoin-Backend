<?php

declare(strict_types=1);

namespace Modules\Cart\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Services\CartService;
use Modules\Currency\App\Models\Currency;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * REQ-056-001 — Cart resolves currency through CurrencyServiceInterface.
 *
 * Regression guard: the currency a new cart ends up with must be byte-
 * identical to before the architecture fix, in BOTH the found and fallback
 * cases. Exercises resolveCurrencyId() through the public
 * getOrCreateForUser() entry point (it is protected inside CartService).
 *
 * Mirrors CartTenantIsolationTest's seeding style (full model creates) so the
 * Cart model's tenant_id/user_id/currency_id write path runs end-to-end.
 */
class CartCurrencyResolutionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'CCUR',
            'email' => 'ccur@example.test',
            'phone' => '+8920999001',
            'is_active' => 1,
        ]);

        $this->user = User::create([
            'name' => 'Currency Buyer',
            'email' => 'ccur.buyer@example.test',
            'phone' => '+8920999002',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'tenant_id' => $this->tenant->id,
        ]);
    }

    public function test_cart_service_has_no_direct_currency_model_import(): void
    {
        $source = (string) file_get_contents(
            // Tests/Feature -> Tests -> Cart: two levels, not three, or the
            // path lands on `Modules/App/...` and the read fails outright.
            dirname(__DIR__, 2).'/App/Services/CartService.php'
        );

        $this->assertStringNotContainsString(
            'Modules\Currency\App\Models\Currency',
            $source,
            'CartService must not import the Currency Eloquent model (constitution Principle II).'
        );

        $this->assertStringContainsString(
            'CurrencyServiceInterface',
            $source,
            'CartService must resolve currency through CurrencyServiceInterface.'
        );
    }

    public function test_resolves_the_configured_default_currency_when_it_exists(): void
    {
        config(['cart.default_currency' => 'USD']);
        $usdId = Currency::create([
            'code' => 'USD',
            'name' => 'US Dollar',
            'symbol' => '$',
            'exchange_rate' => '1.00',
            'is_active' => 1,
        ])->id;

        /** @var CartService $cartService */
        $cartService = app(CartServiceInterface::class);
        $cart = $cartService->getOrCreateForUser($this->user->id, $this->tenant->id);

        $this->assertSame($usdId, (int) $cart->currency_id, 'a cart with a valid configured default currency must resolve that currency');
    }

    public function test_falls_back_to_the_first_row_when_default_code_is_missing(): void
    {
        // Misconfiguration: default code is USD, but only EUR exists.
        // Cart's existing degrade-gracefully behavior must pick the first
        // currency row by id — unchanged outcome, now via the contract.
        config(['cart.default_currency' => 'USD']);
        $firstId = Currency::create([
            'code' => 'EUR',
            'name' => 'Euro',
            'symbol' => '€',
            'exchange_rate' => '0.92',
            'is_active' => 1,
        ])->id;

        /** @var CartService $cartService */
        $cartService = app(CartServiceInterface::class);
        $cart = $cartService->getOrCreateForUser($this->user->id, $this->tenant->id);

        $this->assertSame($firstId, (int) $cart->currency_id, 'fallback must resolve the first currency row — preserving Cart\'s existing behaviour');
    }

    public function test_throws_when_no_currency_rows_exist(): void
    {
        // Terminal case: empty currencies table. Unchanged pre/post — Cart
        // throws its own \RuntimeException rather than silently creating a
        // cart with currency_id = null.
        config(['cart.default_currency' => 'USD']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No currency is configured');

        /** @var CartService $cartService */
        $cartService = app(CartServiceInterface::class);
        $cartService->getOrCreateForUser($this->user->id, $this->tenant->id);
    }

    public function test_active_payable_currency_is_snapshotted_and_new_carts_bypass_inactive_preferences(): void
    {
        config(['cart.default_currency' => 'USD']);
        $default = Currency::factory()->create(['code' => 'USD', 'is_active' => 0]);
        $preferred = Currency::factory()->create(['code' => 'EGP', 'is_active' => 1]);
        $fallback = Currency::factory()->create(['code' => 'EUR', 'is_active' => 1]);
        TenantSetting::query()->where('tenant_id', $this->tenant->id)->update(['currency_id' => $preferred->id]);
        $carts = app(CartServiceInterface::class);
        $original = $carts->getOrCreateForUser($this->user->id, $this->tenant->id);
        $this->assertSame($preferred->id, (int) $original->currency_id);

        $preferred->update(['is_active' => 0]);
        $newBuyer = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->assertSame($fallback->id, (int) $carts->getOrCreateForUser($newBuyer->id, $this->tenant->id)->currency_id);
        $retained = $carts->getOrCreateForUser($this->user->id, $this->tenant->id);
        $this->assertSame($preferred->id, (int) $retained->currency_id);
        $this->assertSame('EGP', $retained->currency?->code);

        $default->update(['is_active' => 1]);
        $thirdBuyer = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->assertSame($default->id, (int) $carts->getOrCreateForUser($thirdBuyer->id, $this->tenant->id)->currency_id);
    }
}
