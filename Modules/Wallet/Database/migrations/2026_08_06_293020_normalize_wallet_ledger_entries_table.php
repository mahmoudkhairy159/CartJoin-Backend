<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Corrective migration for wallet_ledger_entries (T013).
 *
 * The scaffold:
 *   - used DECIMAL(12,2);
 *   - used a credit/debit native enum (no semantic entry type);
 *   - lacked balance_before (cannot prove the chain), idempotency/source-event
 *     keys, payload hash, actor, currency, reason, effective_at, reversal links,
 *     and public_id.
 *   - cascaded on wallet_account_id (would erase history on account removal).
 *
 * This migration adds replacement columns nullable, backfills a deterministic
 * balance_before chain per account (ordered by id), maps legacy credit/debit to
 * semantic types, generates stable keys for legacy rows, then enforces
 * constraints. Preflight aborts if the chain cannot be reproduced.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_ledger_entries', function (Blueprint $table): void {
            $table->uuid('public_id')->nullable()->after('id');
            $table->unsignedBigInteger('currency_id')->nullable()->after('wallet_account_id');
            $table->unsignedTinyInteger('entry_type')->nullable()->after('currency_id');
            $table->decimal('amount_new', 10, 2)->nullable()->after('entry_type');
            $table->decimal('balance_before', 10, 2)->nullable()->after('amount_new');
            $table->decimal('balance_after_new', 10, 2)->nullable()->after('balance_before');
            $table->string('idempotency_key', 191)->nullable()->after('balance_after_new');
            $table->string('source_event_key', 191)->nullable()->after('idempotency_key');
            $table->char('payload_hash', 64)->nullable()->after('source_event_key');
            $table->string('source_line_key', 191)->nullable()->after('payload_hash');
            $table->unsignedBigInteger('reversal_of_entry_id')->nullable()->after('source_line_key');
            $table->nullableMorphs('actor');
            $table->string('reason_code', 64)->nullable()->after('actor_id');
            $table->string('description_new', 500)->nullable()->after('reason_code');
            $table->json('metadata')->nullable()->after('description_new');
            $table->string('correlation_id', 191)->nullable()->after('metadata');
            $table->timestamp('effective_at')->nullable()->after('correlation_id');
        });

        // Backfill the deterministic balance_before chain per account, ordered by id.
        // Map legacy credit/debit to semantic types: legacy credit → MIGRATION_CREDIT (11),
        // legacy debit → MIGRATION_DEBIT (12).
        $accountIds = DB::table('wallet_ledger_entries')->distinct()->pluck('wallet_account_id');

        foreach ($accountIds as $accountId) {
            $rows = DB::table('wallet_ledger_entries')
                ->where('wallet_account_id', $accountId)
                ->orderBy('id')
                ->get();

            $running = '0.00';
            foreach ($rows as $row) {
                $amount = bcadd((string) ($row->amount ?? '0'), '0', 2);
                $isCredit = ($row->type ?? 'credit') === 'credit';
                $entryType = $isCredit ? 11 : 12; // MIGRATION_CREDIT / MIGRATION_DEBIT
                $before = $running;
                $after = $isCredit ? bcadd($before, $amount, 2) : bcsub($before, $amount, 2);

                if (bccomp($after, '0.00', 2) < 0
                    || bccomp($after, bcadd((string) ($row->balance_after ?? '0'), '0', 2), 2) !== 0) {
                    throw new RuntimeException('wallet_ledger_entries preflight failed: invalid legacy chain for account '.$accountId.'.');
                }

                DB::table('wallet_ledger_entries')->where('id', $row->id)->update([
                    'public_id' => (string) Str::uuid(),
                    'currency_id' => DB::table('wallet_accounts')->where('id', $accountId)->value('currency_id'),
                    'entry_type' => $entryType,
                    'amount_new' => $amount,
                    'balance_before' => $before,
                    'balance_after_new' => $after,
                    'idempotency_key' => 'legacy-entry:'.$row->id,
                    'source_event_key' => 'legacy:'.$accountId.':'.$row->id,
                    'payload_hash' => hash('sha256', $row->id.'|'.$amount.'|'.($isCredit ? 'credit' : 'debit')),
                    'description_new' => $row->description,
                    'metadata' => null,
                    'correlation_id' => 'legacy-migration',
                    'effective_at' => $row->created_at,
                ]);

                $running = $after;
            }

            $projected = bcadd((string) DB::table('wallet_accounts')->where('id', $accountId)->value('balance'), '0', 2);
            if (bccomp($running, $projected, 2) !== 0) {
                throw new RuntimeException('wallet_ledger_entries preflight failed: ledger/account mismatch for account '.$accountId.'.');
            }
        }

        // Enforce non-null where data was backfilled.
        Schema::table('wallet_ledger_entries', function (Blueprint $table): void {
            $table->uuid('public_id')->nullable(false)->change();
            $table->unsignedBigInteger('currency_id')->nullable(false)->change();
            $table->unsignedTinyInteger('entry_type')->nullable(false)->change();
            $table->decimal('amount_new', 10, 2)->nullable(false)->change();
            $table->decimal('balance_before', 10, 2)->nullable(false)->change();
            $table->decimal('balance_after_new', 10, 2)->nullable(false)->change();
            $table->string('idempotency_key', 191)->nullable(false)->change();
            $table->string('source_event_key', 191)->nullable(false)->change();
            $table->char('payload_hash', 64)->nullable(false)->change();

            // Retention-safe FKs: account restrict (no cascade erase), currency restrict.
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');
            $table->foreign('reversal_of_entry_id')->references('id')->on('wallet_ledger_entries')->onDelete('restrict');

            // Account FK: change cascade → restrict so an account removal cannot erase history.
            $table->dropForeign('wallet_ledger_entries_wallet_account_id_foreign');
            $table->foreign('wallet_account_id')->references('id')->on('wallet_accounts')->onDelete('restrict');

            // Unique tenant-scoped identity keys (exact-once).
            $table->unique(['tenant_id', 'idempotency_key'], 'wallet_ledger_tenant_idempotency_unique');
            $table->unique(['tenant_id', 'source_event_key'], 'wallet_ledger_tenant_source_unique');
            $table->unique('public_id', 'wallet_ledger_public_id_unique');

            // An entry carries at most ONE compensation (data model §2). NULLs are
            // not compared by a UNIQUE index, so un-reversed entries are unaffected
            // while a second compensation for the same original is rejected by the
            // database even if the service guard is bypassed.
            $table->unique('reversal_of_entry_id', 'wallet_ledger_reversal_of_unique');

            // Indexes for reads.
            $table->index(['tenant_id', 'wallet_account_id', 'created_at'], 'wallet_ledger_tenant_account_created_index');
            $table->index(['tenant_id', 'entry_type', 'created_at'], 'wallet_ledger_tenant_type_created_index');
            $table->index(['tenant_id', 'source_type', 'source_id'], 'wallet_ledger_tenant_source_index');
        });

        // Swap legacy columns out now that replacements are validated.
        Schema::table('wallet_ledger_entries', function (Blueprint $table): void {
            $table->dropColumn(['type', 'amount', 'balance_after', 'description']);
            $table->renameColumn('amount_new', 'amount');
            $table->renameColumn('balance_after_new', 'balance_after');
            $table->renameColumn('description_new', 'description');
        });
    }

    public function down(): void
    {
        // Data model §13: the reverse migration restores the legacy schema only
        // when it is representable. The legacy shape had a single credit/debit
        // flag with no semantics, so only rows that originated there
        // (MIGRATION_CREDIT / MIGRATION_DEBIT) can round-trip. Flattening a
        // REVERSAL_DEBIT or CHECKOUT_DEBIT into a bare "debit" would destroy
        // financial meaning, so abort before touching any data instead.
        $unrepresentable = DB::table('wallet_ledger_entries')
            ->whereNotIn('entry_type', [11, 12]) // MIGRATION_CREDIT / MIGRATION_DEBIT
            ->count();

        if ($unrepresentable > 0) {
            throw new RuntimeException(
                'wallet_ledger_entries rollback aborted: '.$unrepresentable.' entries use semantic types '
                .'that the legacy credit/debit column cannot represent. Export and archive Wallet ledger '
                .'history before rolling this migration back.'
            );
        }

        Schema::table('wallet_ledger_entries', function (Blueprint $table): void {
            $table->string('type_legacy', 16)->nullable()->after('entry_type');
            $table->decimal('amount_legacy', 12, 2)->nullable()->after('amount');
            $table->decimal('balance_after_legacy', 12, 2)->nullable()->after('balance_before');
            $table->string('description_legacy')->nullable()->after('description');
        });

        // Reverse-map semantic entry types back to credit/debit for the lossless subset.
        DB::table('wallet_ledger_entries')->orderBy('id')->chunkById(200, function ($rows): void {
            foreach ($rows as $row) {
                $isCredit = in_array((int) $row->entry_type, [1, 2, 3, 4, 7, 9, 11], true);
                DB::table('wallet_ledger_entries')->where('id', $row->id)->update([
                    'type_legacy' => $isCredit ? 'credit' : 'debit',
                    'amount_legacy' => $row->amount,
                    'balance_after_legacy' => $row->balance_after,
                    'description_legacy' => $row->description,
                ]);
            }
        });

        Schema::table('wallet_ledger_entries', function (Blueprint $table): void {
            // Drop FKs/indexes added by up()
            $table->dropForeign('wallet_ledger_entries_currency_id_foreign');
            $table->dropForeign('wallet_ledger_entries_reversal_of_entry_id_foreign');
            $table->dropForeign('wallet_ledger_entries_wallet_account_id_foreign');
            $table->dropUnique('wallet_ledger_tenant_idempotency_unique');
            $table->dropUnique('wallet_ledger_tenant_source_unique');
            $table->dropUnique('wallet_ledger_public_id_unique');
            $table->dropUnique('wallet_ledger_reversal_of_unique');
            $table->dropIndex('wallet_ledger_tenant_account_created_index');
            $table->dropIndex('wallet_ledger_tenant_type_created_index');
            $table->dropIndex('wallet_ledger_tenant_source_index');
            $table->dropMorphs('actor');

            $table->dropColumn([
                'public_id', 'currency_id', 'entry_type', 'balance_before', 'idempotency_key',
                'source_event_key', 'payload_hash', 'source_line_key', 'reversal_of_entry_id',
                'reason_code', 'metadata', 'correlation_id', 'effective_at',
                'amount', 'balance_after', 'description',
            ]);

            $table->renameColumn('type_legacy', 'type');
            $table->renameColumn('amount_legacy', 'amount');
            $table->renameColumn('balance_after_legacy', 'balance_after');
            $table->renameColumn('description_legacy', 'description');

            $table->enum('type', ['credit', 'debit'])->default('credit')->change();
            $table->decimal('amount', 12, 2)->default(0)->change();
            $table->decimal('balance_after', 12, 2)->default(0)->change();

            $table->foreign('wallet_account_id')->references('id')->on('wallet_accounts')->onDelete('cascade');
        });
    }
};
