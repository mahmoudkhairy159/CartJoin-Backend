<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Wallet\App\DTOs\Ledger\CreditWalletData;
use Modules\Wallet\App\DTOs\Ledger\DebitWalletData;
use Modules\Wallet\App\DTOs\Ledger\ReverseWalletEntryData;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Exceptions\WalletIdempotencyConflictException;
use Modules\Wallet\App\Exceptions\WalletStateConflictException;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletLedgerEntry;
use Modules\Wallet\App\Repositories\WalletAccountRepository;
use Modules\Wallet\App\Repositories\WalletLedgerEntryRepository;
use Modules\Wallet\App\Services\WalletAccountService;
use Modules\Wallet\App\Services\WalletAuditService;
use Modules\Wallet\App\Services\WalletLedgerService;
use Modules\Wallet\App\Support\SourceEventKeyBuilder;
use Tests\TestCase;

/**
 * Ledger posting, balance-chain, immutable, replay, and conflict tests (T047).
 *
 * Per project policy, tests are written but NOT executed without explicit
 * user confirmation.
 */
final class WalletLedgerServiceTest extends TestCase
{
    use RefreshDatabase;

    private WalletLedgerService $ledger;

    private WalletAccountService $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledger = new WalletLedgerService(
            app(WalletLedgerEntryRepository::class),
            app(WalletAccountRepository::class),
            app(WalletAuditService::class),
        );
        $this->accounts = app(WalletAccountService::class);
    }

    public function test_credit_posts_balance_and_balance_after(): void
    {
        $accountId = $this->accounts->resolveOrCreate(1, 1, 1);
        $entry = $this->ledger->credit($this->creditData($accountId, '100.00'));

        $this->assertSame('100.00', (string) $entry->amount);
        $this->assertSame('0.00', (string) $entry->balance_before);
        $this->assertSame('100.00', (string) $entry->balance_after);

        $account = app(WalletAccountRepository::class)->lockById(1, $accountId);
        $this->assertSame('100.00', (string) $account->balance);
    }

    public function test_replay_same_key_returns_original_entry(): void
    {
        $accountId = $this->accounts->resolveOrCreate(1, 1, 1);
        $first = $this->ledger->credit($this->creditData($accountId, '50.00'));
        $replay = $this->ledger->credit($this->creditData($accountId, '50.00'));

        $this->assertSame($first->id, $replay->id);

        $account = app(WalletAccountRepository::class)->lockById(1, $accountId);
        $this->assertSame('50.00', (string) $account->balance);
    }

    public function test_reuse_key_with_changed_payload_conflicts(): void
    {
        $accountId = $this->accounts->resolveOrCreate(1, 1, 1);
        $this->ledger->credit($this->creditData($accountId, '50.00'));

        $this->expectException(WalletIdempotencyConflictException::class);
        $this->ledger->credit($this->creditData($accountId, '75.00'));
    }

    public function test_debit_below_zero_blocked(): void
    {
        $accountId = $this->accounts->resolveOrCreate(1, 1, 1);

        $this->expectException(WalletStateConflictException::class);
        $this->ledger->debit($this->debitData($accountId, '25.00'));
    }

    public function test_projected_credit_cannot_exceed_decimal_storage_capacity(): void
    {
        $tenant = \Modules\Tenant\App\Models\Tenant::factory()->create();
        $user = \Modules\User\App\Models\User::factory()->create(['tenant_id' => $tenant->id]);
        $currency = \Modules\Currency\App\Models\Currency::factory()->create();
        $account = $this->accounts->resolveOrCreate($tenant->id, $user->id, $currency->id);
        $credit = fn (string $amount, string $key): CreditWalletData => new CreditWalletData(
            $tenant->id, $account, $currency->id, $amount, WalletLedgerEntryType::GOODWILL_CREDIT, $key, $key,
            SourceEventKeyBuilder::payloadHash($key),
        );
        $this->ledger->credit($credit('99999999.99', 'max-credit'));
        try {
            $this->ledger->credit($credit('0.01', 'overflow'));
            self::fail('A credit above the database precision must be refused before writing.');
        } catch (\Modules\Wallet\App\Exceptions\WalletInvalidAmountException) {
            self::assertSame('99999999.99', (string) app(WalletAccountRepository::class)->lockById($tenant->id, $account)->balance);
            self::assertNull(app(WalletLedgerEntryRepository::class)->findByIdempotencyKey($tenant->id, 'overflow'));
        }
    }

    public function test_balance_chain_reproducible_from_entries(): void
    {
        $accountId = $this->accounts->resolveOrCreate(1, 1, 1);
        $this->ledger->credit($this->creditData($accountId, '100.00', 'k1', 's1'));
        $this->ledger->debit($this->debitData($accountId, '25.00', 'k2', 's2'));

        $signed = app(WalletLedgerEntryRepository::class)->sumSignedForAccount(1, $accountId);
        $account = app(WalletAccountRepository::class)->lockById(1, $accountId);

        $this->assertSame('75.00', $signed);
        $this->assertSame('75.00', (string) $account->balance);
    }

    public function test_reversal_updates_ledger_and_account_projection_once(): void
    {
        $accountId = $this->accounts->resolveOrCreate(1, 1, 1);
        $original = $this->ledger->credit($this->creditData($accountId, '40.00'));
        $data = new ReverseWalletEntryData(
            tenantId: 1,
            entryId: (int) $original->id,
            idempotencyKey: 'reverse-k1',
            sourceEventKey: 'reverse-s1',
            payloadHash: SourceEventKeyBuilder::payloadHash('reverse|'.$original->id),
        );

        $first = $this->ledger->reverse($data);
        $replay = $this->ledger->reverse($data);

        $this->assertSame($first->id, $replay->id);
        $this->assertSame('0.00', (string) app(WalletAccountRepository::class)->lockById(1, $accountId)->balance);
        $this->assertSame('0.00', app(WalletLedgerEntryRepository::class)->sumSignedForAccount(1, $accountId));
    }

    public function test_an_entry_cannot_be_reversed_twice_under_different_keys(): void
    {
        $accountId = $this->accounts->resolveOrCreate(1, 1, 1);
        $original = $this->ledger->credit($this->creditData($accountId, '40.00'));

        $this->ledger->reverse(new ReverseWalletEntryData(
            tenantId: 1,
            entryId: (int) $original->id,
            idempotencyKey: 'reverse-k1',
            sourceEventKey: 'reverse-s1',
            payloadHash: SourceEventKeyBuilder::payloadHash('reverse|'.$original->id),
        ));

        // A fresh key is NOT a replay — it is a second compensation for an entry
        // that may carry only one, and would move real value a second time.
        try {
            $this->ledger->reverse(new ReverseWalletEntryData(
                tenantId: 1,
                entryId: (int) $original->id,
                idempotencyKey: 'reverse-k2',
                sourceEventKey: 'reverse-s2',
                payloadHash: SourceEventKeyBuilder::payloadHash('reverse-again|'.$original->id),
            ));
            $this->fail('A second compensation for the same entry must be rejected.');
        } catch (WalletStateConflictException $exception) {
            $this->assertSame('wallet-entry-already-reversed', $exception->getErrorCode());
        }

        $this->assertSame('0.00', (string) app(WalletAccountRepository::class)->lockById(1, $accountId)->balance);
        $this->assertSame(
            1,
            WalletLedgerEntry::query()->where('reversal_of_entry_id', $original->id)->count(),
        );
    }

    public function test_general_debit_cannot_consume_held_balance(): void
    {
        $accountId = $this->accounts->resolveOrCreate(1, 1, 1);
        $this->ledger->credit($this->creditData($accountId, '100.00'));
        WalletAccount::query()->whereKey($accountId)->update(['held_balance' => '80.00']);

        $this->expectException(WalletStateConflictException::class);
        $this->ledger->debit($this->debitData($accountId, '25.00'));
    }

    private function creditData(int $accountId, string $amount, string $key = 'k1', string $source = 's1'): CreditWalletData
    {
        return new CreditWalletData(
            tenantId: 1,
            walletAccountId: $accountId,
            currencyId: 1,
            amount: $amount,
            entryType: WalletLedgerEntryType::GOODWILL_CREDIT,
            idempotencyKey: $key,
            sourceEventKey: $source,
            payloadHash: SourceEventKeyBuilder::payloadHash("credit|1|$accountId|$amount"),
        );
    }

    private function debitData(int $accountId, string $amount, string $key = 'k2', string $source = 's2'): DebitWalletData
    {
        return new DebitWalletData(
            tenantId: 1,
            walletAccountId: $accountId,
            currencyId: 1,
            amount: $amount,
            entryType: WalletLedgerEntryType::MANUAL_DEBIT,
            idempotencyKey: $key,
            sourceEventKey: $source,
            payloadHash: SourceEventKeyBuilder::payloadHash("debit|1|$accountId|$amount"),
        );
    }
}
