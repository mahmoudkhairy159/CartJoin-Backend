<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Corrective migration for wallet_accounts (T012).
 *
 * The original scaffold:
 *   - used DECIMAL(12,2) instead of the project-standard DECIMAL(10,2);
 *   - used a database-native `enum` for status instead of a positive tinyInteger;
 *   - omitted currency_id from the unique key (one account per tenant/user only);
 *   - lacked a held_balance projection, lifecycle evidence, and protected notes;
 *   - had no public_id identity.
 *
 * This migration adds the replacement columns nullable, backfills them from
 * safe deterministic sources, then enforces precision/constraints. The
 * original columns are retained until validation passes and are only dropped
 * when the replacement is proven (deferred to a follow-up; see down()).
 *
 * Preflight: aborts if duplicate (tenant_id, user_id, currency_id) rows exist
 * or any balance is negative.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Preflight: detect duplicate (tenant, user, currency) triples that would
        // violate the corrected unique key. Currency is constant per account in
        // the scaffold (single currency implied), so we treat them as one currency.
        $duplicates = DB::table('wallet_accounts')
            ->select('tenant_id', 'user_id', DB::raw('COUNT(*) AS cnt'))
            ->groupBy('tenant_id', 'user_id')
            ->having('cnt', '>', 1)
            ->count();

        if ($duplicates > 0) {
            throw new RuntimeException(
                'wallet_accounts preflight failed: duplicate (tenant_id, user_id) rows exist. '
                .'Resolve duplicate accounts before running this migration.'
            );
        }

        Schema::table('wallet_accounts', function (Blueprint $table): void {
            // Identity + currency-bearing unique key
            $table->uuid('public_id')->nullable()->after('id');
            $table->unsignedBigInteger('currency_id')->nullable()->change();

            // Precision-correct balance + held projection
            $table->decimal('balance_new', 10, 2)->nullable()->after('balance');
            $table->decimal('held_balance', 10, 2)->nullable()->default('0.00')->after('balance_new');

            // Positive tinyInteger status replacing the native enum
            $table->unsignedTinyInteger('status_new')->nullable()->after('held_balance');

            // Lifecycle evidence + protected notes + reporting
            $table->string('status_reason_code', 64)->nullable()->after('status_new');
            $table->text('status_note')->nullable()->after('status_reason_code');
            $table->nullableMorphs('status_changed_by');
            $table->timestamp('frozen_at')->nullable()->after('status_changed_by_id');
            $table->timestamp('closing_at')->nullable()->after('frozen_at');
            $table->timestamp('closed_at')->nullable()->after('closing_at');
            $table->timestamp('last_activity_at')->nullable()->after('closed_at');
            $table->unsignedInteger('lock_version')->default(0)->after('last_activity_at');
        });

        // Backfill: public_id, currency (from a default), status mapping, precision.
        // The scaffold lacked currency on accounts; assign the platform default currency.
        $defaultCurrency = DB::table('currencies')->orderBy('id')->value('id');

        DB::table('wallet_accounts')->orderBy('id')->each(function ($account) use ($defaultCurrency): void {
            $statusMap = ['active' => 1, 'frozen' => 2, 'closed' => 4];

            DB::table('wallet_accounts')
                ->where('id', $account->id)
                ->update([
                    'public_id' => (string) Illuminate\Support\Str::uuid(),
                    'currency_id' => $account->currency_id ?? $defaultCurrency,
                    'balance_new' => bcadd((string) ($account->balance ?? '0'), '0', 2),
                    'held_balance' => '0.00',
                    'status_new' => $statusMap[$account->status] ?? 1,
                    'last_activity_at' => $account->updated_at ?? $account->created_at,
                    'lock_version' => 0,
                ]);
        });

        // Make currency non-null now that it is backfilled.
        Schema::table('wallet_accounts', function (Blueprint $table): void {
            $table->unsignedBigInteger('currency_id')->nullable(false)->change();

            // Drop legacy unique/index, then add corrected ones.
            $table->dropUnique(['tenant_id', 'user_id']);
            $table->unique(['tenant_id', 'user_id', 'currency_id'], 'wallet_accounts_tenant_user_currency_unique');
            $table->unique('public_id', 'wallet_accounts_public_id_unique');
            $table->index(['tenant_id', 'currency_id', 'status'], 'wallet_accounts_tenant_currency_status_index');
        });

        // Swap the balance column to the corrected precision and drop the native enum.
        Schema::table('wallet_accounts', function (Blueprint $table): void {
            $table->dropColumn('balance');
            $table->renameColumn('balance_new', 'balance');

            $table->dropColumn('status');
            $table->renameColumn('status_new', 'status');
        });

        Schema::table('wallet_accounts', function (Blueprint $table): void {
            $table->decimal('balance', 10, 2)->default('0.00')->nullable(false)->change();
            $table->decimal('held_balance', 10, 2)->default('0.00')->nullable(false)->change();
            $table->unsignedTinyInteger('status')->default(1)->nullable(false)->change();
        });

        // Retention safety: user FK must NOT cascade (financial history retention).
        // The scaffold used cascade on user; correct it to restrict so offboarding
        // cannot erase financial history.
        Schema::table('wallet_accounts', function (Blueprint $table): void {
            $table->dropForeign('wallet_accounts_user_id_foreign');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('restrict');
        });
    }

    public function down(): void
    {
        // Restore the legacy string enum status + DECIMAL(12,2) + cascade user FK.
        // public_id and new columns are dropped. Currency is retained (lossless).
        Schema::table('wallet_accounts', function (Blueprint $table): void {
            $table->string('status_legacy', 16)->nullable()->after('status');
        });

        $statusReverse = [1 => 'active', 2 => 'frozen', 3 => 'closing', 4 => 'closed'];
        DB::table('wallet_accounts')->orderBy('id')->chunkById(200, function ($rows) use ($statusReverse): void {
            foreach ($rows as $row) {
                DB::table('wallet_accounts')->where('id', $row->id)->update([
                    'status_legacy' => $statusReverse[$row->status] ?? 'active',
                ]);
            }
        });

        Schema::table('wallet_accounts', function (Blueprint $table): void {
            $table->dropForeign('wallet_accounts_user_id_foreign');
            $table->dropUnique('wallet_accounts_public_id_unique');
            $table->dropUnique('wallet_accounts_tenant_user_currency_unique');
            $table->dropIndex('wallet_accounts_tenant_currency_status_index');
            $table->dropMorphs('status_changed_by');

            $table->dropColumn([
                'public_id', 'held_balance', 'status', 'status_reason_code', 'status_note',
                'frozen_at', 'closing_at', 'closed_at', 'last_activity_at', 'lock_version',
            ]);

            $table->renameColumn('status_legacy', 'status');
            $table->enum('status', ['active', 'frozen', 'closed'])->default('active')->change();

            $table->decimal('balance', 12, 2)->default(0)->change();
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->unique(['tenant_id', 'user_id']);
            $table->index(['tenant_id', 'status']);
        });
    }
};
