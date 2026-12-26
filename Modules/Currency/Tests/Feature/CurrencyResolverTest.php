<?php

declare(strict_types=1);

namespace Modules\Currency\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Currency\App\Contracts\CurrencyServiceInterface;
use Modules\Currency\App\Models\Currency;
use Modules\TenantAdmin\App\Repositories\TenantPermissionRepository;
use Tests\TestCase;

/**
 * REQ-056-002 — CurrencyServiceInterface::findDefault(string $preferredCode): ?Currency.
 *
 * The producer-owned fallback-lookup method consumed by Modules\Cart's
 * CartService::resolveCurrencyId(). Verifies the three documented behaviors:
 *  - preferred code exists → that currency is returned;
 *  - preferred code missing → the first currency row by id (fallback);
 *  - table entirely empty → null (Cart throws its own \RuntimeException then).
 *
 * Seeded directly via DB::table() (FKs disabled in the test env) —
 * `currencies` is deliberately global, non-tenant-scoped reference data, so
 * no tenant_id is involved.
 */
class CurrencyResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_read_access_to_platform_currencies_is_grantable_to_tenant_staff(): void
    {
        $permissions = app(TenantPermissionRepository::class)->getValidPermissionKeys();
        $this->assertSame(['currencies.show'], array_values(array_filter(
            $permissions, static fn (string $key): bool => str_starts_with($key, 'currencies.'),
        )));
    }

    private function insertCurrency(string $code, int $isActive = 1): int
    {
        return DB::table('currencies')->insertGetId([
            'code' => $code,
            'symbol' => '$',
            'exchange_rate' => 1.000000,
            'is_active' => $isActive,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_public_currency_list_ignores_untrusted_controller_configuration(): void
    {
        $active = $this->insertCurrency('AED');
        $this->insertCurrency('EUR', 0);

        foreach (['', '?_config=invalid'] as $suffix) {
            $this->getJson('/api/user/v1/currencies'.$suffix)
                ->assertOk()->assertJsonCount(1, 'data.data')
                ->assertJsonPath('data.data.0.id', $active);
        }
    }

    public function test_interface_is_bound(): void
    {
        $this->assertInstanceOf(
            CurrencyServiceInterface::class,
            app(CurrencyServiceInterface::class)
        );
    }

    public function test_returns_the_preferred_currency_when_it_exists(): void
    {
        $usdId = $this->insertCurrency('USD');
        $this->insertCurrency('EUR');

        $currency = app(CurrencyServiceInterface::class)->findDefault('USD');

        $this->assertNotNull($currency);
        $this->assertSame('USD', $currency->code);
        $this->assertSame($usdId, $currency->id);
    }

    public function test_falls_back_to_the_first_row_when_preferred_code_is_missing(): void
    {
        // Insert in an order where USD is NOT first by id, then ask for a
        // nonexistent code — the fallback must be the lowest-id row.
        $firstId = $this->insertCurrency('EUR');
        $this->insertCurrency('USD');

        $currency = app(CurrencyServiceInterface::class)->findDefault('NONEXISTENT');

        $this->assertNotNull($currency, 'fallback must resolve to the first currency row');
        $this->assertSame($firstId, $currency->id, 'fallback must be the first row ordered by id — preserving Cart\'s existing behaviour');
    }

    public function test_returns_null_when_no_currency_rows_exist(): void
    {
        $currency = app(CurrencyServiceInterface::class)->findDefault('USD');

        $this->assertNull($currency, 'an empty currencies table must resolve null (Cart throws its own RuntimeException)');
    }

    public function test_does_not_filter_by_is_active_preserving_existing_semantics(): void
    {
        // research.md R3: no is_active filter is introduced by this audit.
        // The preferred code is inactive yet must still be returned when it
        // matches, exactly as Cart's previous raw query behaved.
        $usdId = $this->insertCurrency('USD', isActive: 0);

        $currency = app(CurrencyServiceInterface::class)->findDefault('USD');

        $this->assertNotNull($currency);
        $this->assertSame($usdId, $currency->id);
    }

    public function test_does_not_throw_on_missing_preferred_code(): void
    {
        $this->insertCurrency('USD');

        // The defining difference vs findByCode(): findDefault() must NOT
        // throw when the preferred code is absent — it falls back instead.
        $currency = app(CurrencyServiceInterface::class)->findDefault('XYZ');

        $this->assertInstanceOf(Currency::class, $currency);
    }
}
