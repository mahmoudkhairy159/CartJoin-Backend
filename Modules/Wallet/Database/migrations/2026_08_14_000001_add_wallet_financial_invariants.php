<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DATA-001 — restrict FK from order_wallet_payments to its required order,
 * plus database-enforced financial check constraints (positive ledger/hold/
 * allocation amounts, nonnegative account balances, and capture/restoration
 * headroom). CHECK constraints are MySQL-only: the test suite runs on
 * SQLite, whose ALTER TABLE cannot add table constraints after creation, and
 * application-level Money/bcmath guards remain the enforcement there.
 *
 * Run only after confirming (via a manual preflight query per environment)
 * that no existing row violates these invariants — a violating row will
 * make this migration fail rather than silently corrupt data further.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_wallet_payments', function (Blueprint $table): void {
            $table->foreign('order_id', 'order_wallet_payments_order_fk')
                ->references('id')
                ->on('orders')
                ->onDelete('restrict');
        });

        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE wallet_ledger_entries ADD CONSTRAINT wallet_ledger_entries_amount_positive CHECK (amount > 0)');
        DB::statement('ALTER TABLE wallet_holds ADD CONSTRAINT wallet_holds_amount_positive CHECK (amount > 0)');
        DB::statement('ALTER TABLE wallet_accounts ADD CONSTRAINT wallet_accounts_balance_nonnegative CHECK (balance >= 0)');
        DB::statement('ALTER TABLE wallet_accounts ADD CONSTRAINT wallet_accounts_held_balance_nonnegative CHECK (held_balance >= 0)');
        DB::statement('ALTER TABLE order_wallet_payment_allocations ADD CONSTRAINT owpa_allocated_amount_positive CHECK (allocated_amount > 0)');
        DB::statement('ALTER TABLE order_wallet_payment_allocations ADD CONSTRAINT owpa_restored_amount_nonnegative CHECK (restored_amount >= 0)');
        DB::statement('ALTER TABLE order_wallet_payment_allocations ADD CONSTRAINT owpa_restored_within_allocated CHECK (restored_amount <= allocated_amount)');
        DB::statement('ALTER TABLE order_wallet_payments ADD CONSTRAINT owp_wallet_amount_nonnegative CHECK (wallet_amount >= 0)');
        DB::statement('ALTER TABLE order_wallet_payments ADD CONSTRAINT owp_external_amount_nonnegative CHECK (external_amount >= 0)');
        DB::statement('ALTER TABLE order_wallet_payments ADD CONSTRAINT owp_captured_amount_nonnegative CHECK (captured_amount >= 0)');
        DB::statement('ALTER TABLE order_wallet_payments ADD CONSTRAINT owp_restored_amount_nonnegative CHECK (restored_amount >= 0)');
        DB::statement('ALTER TABLE order_wallet_payments ADD CONSTRAINT owp_restored_within_captured CHECK (restored_amount <= captured_amount)');
        DB::statement('ALTER TABLE order_wallet_payments ADD CONSTRAINT owp_tender_equation CHECK (wallet_amount + external_amount = eligible_remainder)');
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE order_wallet_payments DROP CONSTRAINT owp_tender_equation');
            DB::statement('ALTER TABLE order_wallet_payments DROP CONSTRAINT owp_restored_within_captured');
            DB::statement('ALTER TABLE order_wallet_payments DROP CONSTRAINT owp_restored_amount_nonnegative');
            DB::statement('ALTER TABLE order_wallet_payments DROP CONSTRAINT owp_captured_amount_nonnegative');
            DB::statement('ALTER TABLE order_wallet_payments DROP CONSTRAINT owp_external_amount_nonnegative');
            DB::statement('ALTER TABLE order_wallet_payments DROP CONSTRAINT owp_wallet_amount_nonnegative');
            DB::statement('ALTER TABLE order_wallet_payment_allocations DROP CONSTRAINT owpa_restored_within_allocated');
            DB::statement('ALTER TABLE order_wallet_payment_allocations DROP CONSTRAINT owpa_restored_amount_nonnegative');
            DB::statement('ALTER TABLE order_wallet_payment_allocations DROP CONSTRAINT owpa_allocated_amount_positive');
            DB::statement('ALTER TABLE wallet_accounts DROP CONSTRAINT wallet_accounts_held_balance_nonnegative');
            DB::statement('ALTER TABLE wallet_accounts DROP CONSTRAINT wallet_accounts_balance_nonnegative');
            DB::statement('ALTER TABLE wallet_holds DROP CONSTRAINT wallet_holds_amount_positive');
            DB::statement('ALTER TABLE wallet_ledger_entries DROP CONSTRAINT wallet_ledger_entries_amount_positive');
        }

        Schema::table('order_wallet_payments', function (Blueprint $table): void {
            $table->dropForeign('order_wallet_payments_order_fk');
        });
    }
};
