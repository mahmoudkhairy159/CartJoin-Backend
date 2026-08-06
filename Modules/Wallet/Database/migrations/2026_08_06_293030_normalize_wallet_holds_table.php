<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Corrective migration for wallet_holds (T014).
 *
 * The scaffold used DECIMAL(12,2), a native active/captured/released enum,
 * a polymorphic `reference` (cart/order) with no idempotency/source-event
 * identity, no capture link, no lifecycle timestamps, and cascade on the
 * account FK. This adds the replacement columns, backfills held_balance on
 * accounts from active holds, maps statuses, and enforces constraints.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_holds', function (Blueprint $table): void {
            $table->uuid('public_id')->nullable()->after('id');
            $table->unsignedBigInteger('currency_id')->nullable()->after('wallet_account_id');
            $table->decimal('amount_new', 10, 2)->nullable()->after('currency_id');
            $table->unsignedTinyInteger('status_new')->nullable()->after('amount_new');
            $table->string('idempotency_key', 191)->nullable()->after('status_new');
            $table->string('source_event_key', 191)->nullable()->after('idempotency_key');
            $table->char('payload_hash', 64)->nullable()->after('source_event_key');
            $table->unsignedBigInteger('cart_id')->nullable()->after('payload_hash');
            $table->unsignedBigInteger('order_id')->nullable()->after('cart_id');
            $table->string('payment_attempt_key', 191)->nullable()->after('order_id');
            $table->unsignedBigInteger('captured_ledger_entry_id')->nullable()->unique()->after('payment_attempt_key');
            $table->timestamp('captured_at')->nullable()->after('expires_at');
            $table->timestamp('released_at')->nullable()->after('captured_at');
            $table->timestamp('expired_at')->nullable()->after('released_at');
            $table->string('release_reason', 191)->nullable()->after('expired_at');
            $table->json('metadata')->nullable()->after('release_reason');
            $table->string('correlation_id', 191)->nullable()->after('metadata');
        });

        $statusMap = ['active' => 1, 'captured' => 2, 'released' => 3];

        DB::table('wallet_holds')->orderBy('id')->chunkById(200, function ($holds) use ($statusMap): void {
            foreach ($holds as $hold) {
                $accountId = $hold->wallet_account_id;
                $currencyId = $hold->currency_id
                    ?? DB::table('wallet_accounts')->where('id', $accountId)->value('currency_id');

                DB::table('wallet_holds')->where('id', $hold->id)->update([
                    'public_id' => (string) Str::uuid(),
                    'currency_id' => $currencyId,
                    'amount_new' => bcadd((string) ($hold->amount ?? '0'), '0', 2),
                    'status_new' => $statusMap[$hold->status] ?? 4, // unknown/expired legacy → EXPIRED
                    'idempotency_key' => 'legacy-hold:'.$hold->id,
                    'source_event_key' => 'legacy-hold:'.$hold->id,
                    'payload_hash' => hash('sha256', 'hold|'.$hold->id.'|'.($hold->amount ?? '0')),
                    'cart_id' => $hold->reference_type === 'cart' ? $hold->reference_id : null,
                    'order_id' => $hold->reference_type === 'order' ? $hold->reference_id : null,
                    'released_at' => in_array($statusMap[$hold->status] ?? null, [3, 4], true) ? $hold->updated_at : null,
                    'expires_at' => $hold->expires_at ?? ($hold->created_at !== null
                        ? Carbon::parse($hold->created_at)->addMinutes(30)
                        : now()),
                ]);
            }
        });

        // Backfill account held_balance from active holds.
        $activeHolds = DB::table('wallet_holds')
            ->where('status_new', 1)
            ->selectRaw('wallet_account_id, SUM(amount_new) AS held')
            ->groupBy('wallet_account_id')
            ->get();

        foreach ($activeHolds as $hold) {
            $balance = bcadd((string) DB::table('wallet_accounts')->where('id', $hold->wallet_account_id)->value('balance'), '0', 2);
            if (bccomp((string) $hold->held, $balance, 2) > 0) {
                throw new RuntimeException('wallet_holds preflight failed: active holds exceed account balance for account '.$hold->wallet_account_id.'.');
            }

            DB::table('wallet_accounts')
                ->where('id', $hold->wallet_account_id)
                ->update(['held_balance' => bcadd((string) $hold->held, '0', 2)]);
        }

        Schema::table('wallet_holds', function (Blueprint $table): void {
            $table->uuid('public_id')->nullable(false)->change();
            $table->unsignedBigInteger('currency_id')->nullable(false)->change();
            $table->decimal('amount_new', 10, 2)->nullable(false)->change();
            $table->unsignedTinyInteger('status_new')->nullable(false)->change();
            $table->string('idempotency_key', 191)->nullable(false)->change();
            $table->string('source_event_key', 191)->nullable(false)->change();
            $table->char('payload_hash', 64)->nullable(false)->change();

            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');
            $table->foreign('captured_ledger_entry_id')->references('id')->on('wallet_ledger_entries')->onDelete('restrict');

            // Account FK: cascade → restrict (history retention).
            $table->dropForeign('wallet_holds_wallet_account_id_foreign');
            $table->foreign('wallet_account_id')->references('id')->on('wallet_accounts')->onDelete('restrict');

            $table->unique(['tenant_id', 'idempotency_key'], 'wallet_holds_tenant_idempotency_unique');
            $table->unique(['tenant_id', 'source_event_key'], 'wallet_holds_tenant_source_unique');
            $table->unique('public_id', 'wallet_holds_public_id_unique');
        });

        Schema::table('wallet_holds', function (Blueprint $table): void {
            $table->dropMorphs('reference');
            $table->dropColumn(['amount', 'status']);
            $table->renameColumn('amount_new', 'amount');
            $table->renameColumn('status_new', 'status');
        });

        Schema::table('wallet_holds', function (Blueprint $table): void {
            $table->decimal('amount', 10, 2)->nullable(false)->default('0.00')->change();
            $table->unsignedTinyInteger('status')->nullable(false)->default(1)->change();
            $table->timestamp('expires_at')->nullable(false)->change();
        });

        // Status-bearing indexes are created only AFTER status_new has been
        // renamed to `status`. Declaring them earlier would have indexed the
        // legacy string column, which is then dropped — leaving each index
        // silently truncated to its remaining columns and every hold lookup
        // (active-for-cart, expiry sweep, order release) unindexed on status.
        Schema::table('wallet_holds', function (Blueprint $table): void {
            $table->index(['tenant_id', 'wallet_account_id', 'status'], 'wallet_holds_tenant_account_status_index');
            $table->index(['tenant_id', 'status', 'expires_at'], 'wallet_holds_tenant_status_expires_index');
            $table->index(['tenant_id', 'cart_id', 'status'], 'wallet_holds_tenant_cart_status_index');
            $table->index(['tenant_id', 'order_id', 'status'], 'wallet_holds_tenant_order_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('wallet_holds', function (Blueprint $table): void {
            $table->decimal('amount_legacy', 12, 2)->nullable()->after('amount');
            $table->string('status_legacy', 16)->nullable()->after('status');
        });

        $statusReverse = [1 => 'active', 2 => 'captured', 3 => 'released', 4 => 'released'];
        DB::table('wallet_holds')->orderBy('id')->chunkById(200, function ($rows) use ($statusReverse): void {
            foreach ($rows as $row) {
                DB::table('wallet_holds')->where('id', $row->id)->update([
                    'amount_legacy' => $row->amount,
                    'status_legacy' => $statusReverse[(int) $row->status] ?? 'active',
                ]);
            }
        });

        Schema::table('wallet_holds', function (Blueprint $table): void {
            $table->dropForeign('wallet_holds_currency_id_foreign');
            $table->dropForeign('wallet_holds_captured_ledger_entry_id_foreign');
            $table->dropForeign('wallet_holds_wallet_account_id_foreign');
            $table->dropUnique('wallet_holds_tenant_idempotency_unique');
            $table->dropUnique('wallet_holds_tenant_source_unique');
            $table->dropUnique('wallet_holds_public_id_unique');
            $table->dropUnique('wallet_holds_captured_ledger_entry_id_unique');
            $table->dropIndex('wallet_holds_tenant_account_status_index');
            $table->dropIndex('wallet_holds_tenant_status_expires_index');
            $table->dropIndex('wallet_holds_tenant_cart_status_index');
            $table->dropIndex('wallet_holds_tenant_order_status_index');

            $table->dropColumn([
                'public_id', 'currency_id', 'idempotency_key', 'source_event_key', 'payload_hash',
                'cart_id', 'order_id', 'payment_attempt_key', 'captured_ledger_entry_id',
                'captured_at', 'released_at', 'expired_at', 'release_reason', 'metadata', 'correlation_id',
                'amount', 'status',
            ]);

            $table->renameColumn('amount_legacy', 'amount');
            $table->renameColumn('status_legacy', 'status');
            $table->enum('status', ['active', 'captured', 'released'])->default('active')->change();
            $table->decimal('amount', 12, 2)->default(0)->change();
            $table->timestamp('expires_at')->nullable()->change();

            $table->nullableMorphs('reference');
            $table->foreign('wallet_account_id')->references('id')->on('wallet_accounts')->onDelete('cascade');
        });
    }
};
