<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Enums\WalletAdjustmentStatus;
use Modules\Wallet\App\Enums\WalletAuditOutcome;
use Modules\Wallet\App\Enums\WalletExportStatus;
use Modules\Wallet\App\Enums\WalletHoldStatus;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Enums\WalletReconciliationCaseType;
use Tests\TestCase;

/**
 * Schema assertions for the corrected Wallet schema (T009–T011).
 *
 * Validates account identity, precision, enum storage, held projection,
 * ledger identity/idempotency/immutability, hold lifecycle, and the new
 * adjustment/order-payment/allocation/reconciliation/audit/export tables.
 *
 * Per project policy, tests are written but NOT executed without explicit
 * user confirmation.
 */
final class WalletSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_wallet_accounts_have_corrected_identity_precision_and_enum_storage(): void
    {
        $this->assertTrue(Schema::hasColumns('wallet_accounts', [
            'id', 'public_id', 'tenant_id', 'user_id', 'currency_id',
            'balance', 'held_balance', 'status', 'status_reason_code', 'status_note',
            'frozen_at', 'closing_at', 'closed_at', 'last_activity_at', 'lock_version',
        ]));

        $balanceType = Schema::getColumnType('wallet_accounts', 'balance');
        $this->assertContains($balanceType, ['decimal', 'float', 'numeric']);
        $statusType = Schema::getColumnType('wallet_accounts', 'status');
        $this->assertContains($statusType, ['integer', 'smallint', 'tinyint', 'bigint']);

        // Corrected unique key includes currency.
        $this->assertTrue(collect(Schema::getIndexes('wallet_accounts'))
            ->contains(fn ($idx) => in_array('currency_id', $idx['columns'], true)
                && in_array('tenant_id', $idx['columns'], true)
                && in_array('user_id', $idx['columns'], true)
                && (bool) $idx['unique']));

        $this->assertSame(4, count(WalletAccountStatus::cases()));
    }

    public function test_wallet_ledger_entries_are_immutable_with_exact_once_identity(): void
    {
        $this->assertTrue(Schema::hasColumns('wallet_ledger_entries', [
            'id', 'public_id', 'tenant_id', 'wallet_account_id', 'currency_id',
            'entry_type', 'amount', 'balance_before', 'balance_after',
            'idempotency_key', 'source_event_key', 'payload_hash',
            'actor_type', 'actor_id', 'reason_code', 'description',
            'metadata', 'correlation_id', 'effective_at', 'created_at',
        ]));

        // No updated_at column on the append-only ledger.
        $this->assertFalse(Schema::hasColumn('wallet_ledger_entries', 'updated_at'));

        // Unique tenant-scoped identity keys.
        $indexes = collect(Schema::getIndexes('wallet_ledger_entries'));
        $this->assertTrue($indexes->contains(fn ($i) => in_array('idempotency_key', $i['columns'], true) && $i['unique']));
        $this->assertTrue($indexes->contains(fn ($i) => in_array('source_event_key', $i['columns'], true) && $i['unique']));

        $this->assertSame(15, count(WalletLedgerEntryType::cases()));
        $this->assertTrue(WalletLedgerEntryType::CASHBACK_CREDIT->isCredit());
        $this->assertTrue(WalletLedgerEntryType::CASHBACK_REVERSAL_DEBIT->isDebit());
    }

    public function test_wallet_holds_carry_lifecycle_and_terminal_identity(): void
    {
        $this->assertTrue(Schema::hasColumns('wallet_holds', [
            'id', 'public_id', 'tenant_id', 'wallet_account_id', 'currency_id',
            'amount', 'status', 'idempotency_key', 'source_event_key', 'payload_hash',
            'cart_id', 'order_id', 'captured_ledger_entry_id',
            'expires_at', 'captured_at', 'released_at', 'expired_at', 'release_reason',
        ]));

        // ACTIVE, CAPTURED, RELEASED, EXPIRED + SPLIT (a cart hold divided into
        // per-order child holds by a multi-vendor checkout).
        $this->assertSame(5, count(WalletHoldStatus::cases()));
    }

    public function test_workflow_tables_exist(): void
    {
        $this->assertTrue(Schema::hasTable('wallet_adjustment_requests'));
        $this->assertTrue(Schema::hasTable('order_wallet_payments'));
        $this->assertTrue(Schema::hasTable('order_wallet_payment_allocations'));
        $this->assertTrue(Schema::hasTable('wallet_reconciliation_cases'));
        $this->assertTrue(Schema::hasTable('wallet_audit_events'));
        $this->assertTrue(Schema::hasTable('wallet_exports'));

        $this->assertSame(6, count(WalletAdjustmentStatus::cases()));
        $this->assertSame(range(1, 12), WalletReconciliationCaseType::getValues());
        $this->assertSame(3, count(WalletAuditOutcome::cases()));
        $this->assertSame(5, count(WalletExportStatus::cases()));
    }

    public function test_refund_destination_column_exists(): void
    {
        $this->assertTrue(Schema::hasColumn('refunds', 'destination'));
    }

    public function test_order_tender_totals_columns_exist(): void
    {
        $this->assertTrue(Schema::hasColumns('orders', [
            'payable_total', 'gift_card_total', 'wallet_total', 'external_payment_due',
        ]));
    }
}
