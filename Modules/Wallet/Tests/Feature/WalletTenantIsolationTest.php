<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Wallet\App\Contracts\WalletAccountRepositoryInterface;
use Modules\Wallet\App\Contracts\WalletAccountServiceInterface;
use Modules\Wallet\App\Contracts\WalletLedgerServiceInterface;
use Modules\Wallet\App\DTOs\Ledger\CreditWalletData;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Exceptions\WalletNotFoundException;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletLedgerEntry;
use Modules\Wallet\App\Repositories\WalletAccountRepository;
use Modules\Wallet\App\Support\SourceEventKeyBuilder;
use Tests\TestCase;

/**
 * Customer/tenant/platform authorization and wrong-tenant 404 tests (T048).
 *
 * Proves ownership, 404 isolation, and that request-supplied tenant_id
 * cannot change scope.
 */
final class WalletTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_wrong_user_or_tenant_account_returns_404(): void
    {
        $accounts = app(WalletAccountServiceInterface::class);
        $accountIdA = $accounts->resolveOrCreate(1, 1, 1);

        // Tenant B user cannot see tenant A's account by public id.
        $account = app(WalletAccountRepository::class)->lockById(1, $accountIdA);

        $this->expectException(WalletNotFoundException::class);
        $accounts->ownAccount(tenantId: 2, userId: 1, publicId: (string) $account->public_id);
    }

    public function test_account_is_tenant_user_currency_scoped(): void
    {
        $accounts = app(WalletAccountServiceInterface::class);
        $idSameCurrency = $accounts->resolveOrCreate(1, 1, 1);
        $idOtherCurrency = $accounts->resolveOrCreate(1, 1, 2);

        $this->assertNotSame($idSameCurrency, $idOtherCurrency);
    }

    public function test_credit_only_affects_owning_account(): void
    {
        $accounts = app(WalletAccountServiceInterface::class);
        $ledger = app(WalletLedgerServiceInterface::class);
        $repo = app(WalletAccountRepository::class);

        $accountId = $accounts->resolveOrCreate(1, 1, 1);
        $otherAccountId = $accounts->resolveOrCreate(2, 1, 1);

        $ledger->credit(new CreditWalletData(
            tenantId: 1,
            walletAccountId: $accountId,
            currencyId: 1,
            amount: '100.00',
            entryType: WalletLedgerEntryType::GOODWILL_CREDIT,
            idempotencyKey: 'k1',
            sourceEventKey: 's1',
            payloadHash: SourceEventKeyBuilder::payloadHash('c|1'),
        ));

        $mine = $repo->lockById(1, $accountId);
        $theirs = $repo->lockById(2, $otherAccountId);

        $this->assertSame('100.00', (string) $mine->balance);
        $this->assertSame('0.00', (string) $theirs->balance);
    }

    public function test_rejected_ledger_write_does_not_change_account_balance(): void
    {
        $accountId = app(WalletAccountServiceInterface::class)->resolveOrCreate(1, 1, 1);
        WalletLedgerEntry::saving(static fn (): bool => false);

        try {
            app(WalletLedgerServiceInterface::class)->credit(new CreditWalletData(
                tenantId: 1, walletAccountId: $accountId, currencyId: 1, amount: '100.00',
                entryType: WalletLedgerEntryType::GOODWILL_CREDIT, idempotencyKey: 'cancelled',
                sourceEventKey: 'cancelled', payloadHash: SourceEventKeyBuilder::payloadHash('cancelled'),
            ));
            self::fail('A rejected entry must not post a credit.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Wallet ledger entry was not recorded.', $exception->getMessage());
        }
        $account = app(WalletAccountRepositoryInterface::class)->lockById(1, $accountId);
        self::assertSame('0.00', (string) $account->balance);
        $this->assertDatabaseCount('wallet_ledger_entries', 0);
    }

    public function test_rejected_account_write_cannot_return_a_zero_id(): void
    {
        WalletAccount::saving(static fn (): bool => false);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Wallet account was not recorded.');
        app(WalletAccountServiceInterface::class)->resolveOrCreate(1, 1, 1);
    }
}
