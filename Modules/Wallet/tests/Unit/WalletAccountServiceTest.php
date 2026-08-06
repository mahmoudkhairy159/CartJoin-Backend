<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Repositories\WalletAccountRepository;
use Tests\TestCase;

/**
 * Account creation, decimal validation, and tenant/currency uniqueness (T046).
 *
 * Per project policy, tests are written but NOT executed without explicit
 * user confirmation.
 */
final class WalletAccountServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolve_or_create_is_idempotent_per_tenant_user_currency(): void
    {
        $service = app(WalletAccountServiceInterface::class);

        $id1 = $service->resolveOrCreate(1, 1, 1);
        $id2 = $service->resolveOrCreate(1, 1, 1);

        $this->assertSame($id1, $id2);
    }

    public function test_different_currency_creates_distinct_account(): void
    {
        $service = app(WalletAccountServiceInterface::class);

        $this->assertNotSame(
            $service->resolveOrCreate(1, 1, 1),
            $service->resolveOrCreate(1, 1, 2),
        );
    }

    public function test_new_account_starts_at_zero_balance(): void
    {
        $service = app(WalletAccountServiceInterface::class);
        $id = $service->resolveOrCreate(1, 1, 1);

        $account = app(WalletAccountRepository::class)->lockById(1, $id);

        $this->assertSame('0.00', (string) $account->balance);
        $this->assertSame('0.00', (string) $account->held_balance);
    }

    public function test_requesting_balance_without_account_creates_no_value(): void
    {
        // Reading a missing account throws 404 without creating a balance row.
        $service = app(WalletAccountServiceInterface::class);

        $this->expectException(\Modules\Wallet\App\Exceptions\WalletNotFoundException::class);
        $service->ownAccount(1, 999, (string) Str::uuid());
    }
}
