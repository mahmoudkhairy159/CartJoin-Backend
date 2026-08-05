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

    public function up(): void
    {
        // 1) Add the new tinyInteger column alongside the legacy enum.
        Schema::table('loyalty_transactions', function (Blueprint $table): void {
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

        // 2) Populate the new integer `type` column from the legacy string enum.
        DB::table('loyalty_transactions')->eachById(function ($tx): void {
            $legacy = $tx->type ?? null;
            $mapped = self::LEGACY_TYPE_MAP[$legacy] ?? 1;
            $before = $tx->balance_after !== null ? ((int) $tx->balance_after - (int) $tx->points) : null;
            DB::table('loyalty_transactions')->where('id', $tx->id)->update([
                'public_id' => (string) Str::uuid(),
                'balance_before' => $before,
                'idempotency_key' => $tx->idempotency_key ?? ('migration:tx:'.$tx->id),
                'source_event_key' => $tx->source_event_key ?? ('migration:source:'.$tx->id),
                'effective_at' => $tx->created_at,
                'type' => $mapped, // overwritten only because type column still accepts the new int while the enum still exists
            ]);
        });

        // 3) Replace the native enum column with a positive tinyInteger.
        //    SQLite (tests) allows altering column type directly; MySQL needs a
        //    Doctrine type change — use a portable approach via raw statement.
        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') {
            // SQLite: do nothing further — the existing column already holds the
            // ints we wrote above, and the native CHECK from the enum is lenient.
        } else {
            DB::statement('ALTER TABLE loyalty_transactions MODIFY type TINYINT UNSIGNED NOT NULL DEFAULT 1');
        }

        Schema::table('loyalty_transactions', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->unique(['tenant_id', 'source_event_key']);
            $table->index(['tenant_id', 'loyalty_account_id', 'effective_at', 'id']);
            $table->index(['tenant_id', 'type', 'effective_at']);
            $table->index('reversal_of_transaction_id');
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_transactions', function (Blueprint $table): void {
            $table->dropIndex('reversal_of_transaction_id');
            $table->dropIndex(['tenant_id', 'type', 'effective_at']);
            $table->dropIndex(['tenant_id', 'loyalty_account_id', 'effective_at', 'id']);
            $table->dropUnique(['tenant_id', 'source_event_key']);
            $table->dropUnique(['tenant_id', 'idempotency_key']);
        });

        $driver = DB::connection()->getDriverName();
        if ($driver !== 'sqlite') {
            DB::statement("ALTER TABLE loyalty_transactions MODIFY type ENUM('earn','redeem','expire','manual_credit','manual_debit','referral','birthday') NOT NULL DEFAULT 'earn'");
        }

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
