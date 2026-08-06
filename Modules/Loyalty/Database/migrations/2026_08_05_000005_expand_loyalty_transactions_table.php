<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Expands loyalty_transactions into an append-only ledger: public identity,
 * version linkage, signed before/after balances, idempotency/source keys,
 * reversal linkage, actor, effective time, and reproducibility snapshot.
 *
 * Replaces the legacy native database `enum('type', ...)` column with a
 * positive tinyInteger mapping (LoyaltyTransactionType, 1..15). Legacy string
 * values are mapped explicitly; rollback reverses the mapping.
 */
return new class extends Migration
{
    /** Map of legacy native-enum string => canonical positive int. */
    private const LEGACY_TYPE_MAP = [
        'earn' => 1,           // purchase_earn
        'redeem' => 9,         // redemption_debit
        'expire' => 12,        // expiry_debit
        'manual_credit' => 7,
        'manual_debit' => 8,
        'referral' => 3,       // referral_bonus
        'birthday' => 4,       // birthday_bonus
    ];

    /** Map of canonical positive int => legacy native-enum string. */
    private const CANONICAL_TYPE_MAP = [
        1 => 'earn',
        2 => 'earn',
        3 => 'referral',
        4 => 'birthday',
        5 => 'earn',
        6 => 'earn',
        7 => 'manual_credit',
        8 => 'manual_debit',
        9 => 'redeem',
        10 => 'redeem',
        11 => 'redeem',
        12 => 'expire',
        13 => 'expire',
        14 => 'manual_credit',
        15 => 'manual_debit',
    ];

    public function up(): void
    {
        // Add a temporary integer column instead of writing integers into the
        // legacy native ENUM/CHECK column. That would fail on strict MySQL and
        // on SQLite builds that enforce the generated CHECK constraint.
        Schema::table('loyalty_transactions', function (Blueprint $table): void {
            $table->tinyInteger('type_v2')->unsigned()->nullable()->after('type');
            $table->uuid('public_id')->nullable()->after('id');
            $table->foreignId('program_version_id')->nullable()->after('loyalty_account_id'); // soft ref (added later if needed)
            $table->bigInteger('balance_before')->nullable()->after('points');
            $table->string('idempotency_key', 128)->nullable()->after('balance_after');
            $table->string('source_event_key', 180)->nullable()->after('idempotency_key');
            $table->foreignId('reversal_of_transaction_id')->nullable()->after('source_event_key');
            $table->nullableMorphs('actor');
            $table->timestamp('effective_at')->nullable()->after('actor_id');
            $table->json('calculation_snapshot')->nullable()->after('effective_at');
            $table->json('metadata')->nullable()->after('calculation_snapshot');
        });

        // Populate the temporary column. Fresh installs already use the integer
        // mapping; upgrades may still contain the legacy string values.
        DB::table('loyalty_transactions')->eachById(function ($tx): void {
            $legacy = $tx->type ?? null;
            $mapped = is_numeric($legacy)
                ? max(1, min(15, (int) $legacy))
                : (self::LEGACY_TYPE_MAP[(string) $legacy] ?? 1);
            $before = $tx->balance_after !== null ? ((int) $tx->balance_after - (int) $tx->points) : null;
            DB::table('loyalty_transactions')->where('id', $tx->id)->update([
                'public_id' => (string) Str::uuid(),
                'balance_before' => $before,
                'idempotency_key' => $tx->idempotency_key ?? ('migration:tx:'.$tx->id),
                'source_event_key' => $tx->source_event_key ?? ('migration:source:'.$tx->id),
                'effective_at' => $tx->created_at,
                'type_v2' => $mapped,
            ]);
        });

        Schema::table('loyalty_transactions', function (Blueprint $table): void {
            $table->dropColumn('type');
        });
        Schema::table('loyalty_transactions', function (Blueprint $table): void {
            $table->renameColumn('type_v2', 'type');
        });

        // The temporary column was nullable to make the data migration safe.
        // Every row is populated above, so make the canonical field mandatory.
        Schema::table('loyalty_transactions', function (Blueprint $table): void {
            $table->tinyInteger('type')->unsigned()->default(1)->nullable(false)->change();
        });

        Schema::table('loyalty_transactions', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->unique(['tenant_id', 'source_event_key']);
            // Short name: default auto-name exceeds MySQL's 64-char identifier limit.
            $table->index(
                ['tenant_id', 'loyalty_account_id', 'effective_at', 'id'],
                'ltx_tenant_acct_eff_id_idx'
            );
            $table->index(['tenant_id', 'type', 'effective_at']);
            $table->index('reversal_of_transaction_id');
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_transactions', function (Blueprint $table): void {
            $table->dropIndex('reversal_of_transaction_id');
            $table->dropIndex(['tenant_id', 'type', 'effective_at']);
            $table->dropIndex('ltx_tenant_acct_eff_id_idx');
            $table->dropUnique(['tenant_id', 'source_event_key']);
            $table->dropUnique(['tenant_id', 'idempotency_key']);
        });

        Schema::table('loyalty_transactions', function (Blueprint $table): void {
            // Roll back to a legacy-compatible string without reintroducing a
            // native database ENUM; persisted closed sets stay tinyInteger in
            // every forward schema.
            $table->string('type_legacy', 32)->nullable()->after('type');
        });

        DB::table('loyalty_transactions')->eachById(function ($tx): void {
            DB::table('loyalty_transactions')->where('id', $tx->id)->update([
                'type_legacy' => self::CANONICAL_TYPE_MAP[(int) $tx->type] ?? 'earn',
            ]);
        });

        Schema::table('loyalty_transactions', function (Blueprint $table): void {
            $table->dropColumn('type');
        });
        Schema::table('loyalty_transactions', function (Blueprint $table): void {
            $table->renameColumn('type_legacy', 'type');
        });

        Schema::table('loyalty_transactions', function (Blueprint $table): void {
            $columns = collect(DB::connection()->getSchemaBuilder()->getColumnListing('loyalty_transactions'));
            $drop = array_values(array_filter([
                'public_id', 'program_version_id', 'balance_before', 'idempotency_key',
                'source_event_key', $columns->contains('reversal_of_transaction_id') ? 'reversal_of_transaction_id' : null,
                'actor_type', 'actor_id', 'effective_at', 'calculation_snapshot', 'metadata',
            ]));
            foreach ($drop as $column) {
                if ($columns->contains($column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
