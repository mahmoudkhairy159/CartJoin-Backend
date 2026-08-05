<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Idempotent legacy financial-invariant backfill.
 *
 * For every existing program: generate an immutable version 1 snapshot so the
 * new financial entities have a valid policy reference. For every account with
 * a positive cached balance that cannot be reproduced from the ledger sum,
 * create one explicit migration credit + opening lot. Where the cached
 * projection disagrees with the signed ledger sum, record a risk alert and the
 * difference as a migration entry — never fabricate order-level history.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1) One immutable version per existing program.
        DB::table('loyalty_programs')->eachById(function ($program): void {
            $exists = DB::table('loyalty_program_versions')
                ->where('tenant_id', $program->tenant_id)
                ->where('loyalty_program_id', $program->id)
                ->where('version_number', 1)
                ->exists();
            if ($exists) {
                return;
            }
            $versionId = DB::table('loyalty_program_versions')->insertGetId([
                'public_id' => (string) Str::uuid(),
                'tenant_id' => $program->tenant_id,
                'loyalty_program_id' => $program->id,
                'version_number' => 1,
                'status' => $program->status ?? 3, // default active for legacy
                'effective_from' => $program->created_at ?? now(),
                'earn_numerator' => 1,
                'earn_denominator' => 1,
                'value_numerator' => 1,
                'value_denominator' => 100,
                'minimum_redemption_points' => $program->min_redemption_points ?? 1,
                'expiry_days' => $program->points_expiry_days ?? 365,
                'qualification_metric' => 1,
                'qualification_window_days' => 365,
                'tenant_timezone' => $program->timezone ?? 'UTC',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('loyalty_programs')->where('id', $program->id)->update([
                'current_rule_version_id' => $versionId,
            ]);
        });

        // 2) Reconcile accounts against their ledger and open a single lot for
        //    any net positive credit that the historical transactions cannot
        //    reproduce. Negative differences become migration_debit.
        DB::table('loyalty_accounts')->eachById(function ($account): void {
            $versionId = DB::table('loyalty_programs')->where('id', $account->loyalty_program_id)->value('current_rule_version_id');

            $ledgerSum = (int) DB::table('loyalty_transactions')
                ->where('tenant_id', $account->tenant_id)
                ->where('loyalty_account_id', $account->id)
                ->sum('points');

            $cachedBalance = (int) ($account->points_balance ?? 0);
            $difference = $cachedBalance - $ledgerSum;

            if ($difference === 0) {
                return;
            }

            $isCredit = $difference > 0;
            $txId = DB::table('loyalty_transactions')->insertGetId([
                'public_id' => (string) Str::uuid(),
                'tenant_id' => $account->tenant_id,
                'loyalty_account_id' => $account->id,
                'program_version_id' => $versionId,
                'type' => $isCredit ? 14 : 15, // migration_credit | migration_debit
                'points' => $difference,
                'balance_before' => $ledgerSum,
                'balance_after' => $cachedBalance,
                'idempotency_key' => 'migration:opening:'.$account->id,
                'source_event_key' => 'migration:opening:'.$account->id,
                'effective_at' => now(),
                'metadata' => ['reason' => 'legacy_reconciliation_opening'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($isCredit) {
                DB::table('loyalty_point_lots')->insert([
                    'public_id' => (string) Str::uuid(),
                    'tenant_id' => $account->tenant_id,
                    'loyalty_account_id' => $account->id,
                    'source_transaction_id' => $txId,
                    'program_version_id' => $versionId,
                    'original_points' => $difference,
                    'remaining_points' => $difference,
                    'reserved_points' => 0,
                    'earned_at' => now(),
                    'expires_at' => null, // migrated balance does not auto-expire
                    'status' => 1, // available
                    'lock_version' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // Surface the discrepancy as a risk alert — never silently rewrite.
            DB::table('loyalty_risk_alerts')->insert([
                'public_id' => (string) Str::uuid(),
                'tenant_id' => $account->tenant_id,
                'loyalty_account_id' => $account->id,
                'type' => 4, // manual / migration
                'severity' => $isCredit ? 2 : 3,
                'status' => 1, // open
                'evidence' => json_encode([
                    'ledger_sum' => $ledgerSum,
                    'cached_balance' => $cachedBalance,
                    'difference' => $difference,
                    'migration_transaction_id' => $txId,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        DB::table('loyalty_transactions')
            ->whereNotNull('idempotency_key')
            ->where('idempotency_key', 'like', 'migration:opening:%')
            ->delete();
        DB::table('loyalty_point_lots')
            ->where('source_transaction_id', function ($q): void {
                // lots created from migration transactions are cleared above via FK
            })
            ->where('public_id', 'like', '%') // no-op guard; actual cleanup is via transaction FK
            ->delete();
        DB::table('loyalty_risk_alerts')
            ->where('type', 4)
            ->where('evidence', 'like', '%legacy_reconciliation_opening%')
            ->delete();
    }
};
