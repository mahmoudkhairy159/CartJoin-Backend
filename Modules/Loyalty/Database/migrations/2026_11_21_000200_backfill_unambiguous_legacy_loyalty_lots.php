<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const PREFIX = 'fbace000-12f2-4d15-a65b-';

    public function up(): void
    {
        DB::table('loyalty_accounts')->where('points_balance', '>', 0)->where('reserved_points', 0)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('loyalty_point_lots')
                ->whereColumn('loyalty_account_id', 'loyalty_accounts.id'))
            ->chunkById(100, function ($accounts): void {
                foreach ($accounts as $candidate) {
                    DB::transaction(function () use ($candidate): void {
                        $account = DB::table('loyalty_accounts')->where('tenant_id', $candidate->tenant_id)
                            ->where('id', $candidate->id)->lockForUpdate()->first();
                        if (! $account || (int) $account->reserved_points !== 0 || (int) $account->points_balance <= 0
                            || DB::table('loyalty_point_lots')->where('loyalty_account_id', $account->id)->exists()) {
                            return;
                        }
                        $ledger = DB::table('loyalty_transactions')->where('tenant_id', $account->tenant_id)
                            ->where('loyalty_account_id', $account->id);
                        if ((int) (clone $ledger)->sum('points') !== (int) $account->points_balance) {
                            return;
                        }

                        // Restore backing only for a fully explained positive balance. Reverse FIFO
                        // reconstruction keeps the newest credits after consuming earlier credits.
                        $remaining = (int) $account->points_balance;
                        foreach ($ledger->where('points', '>', 0)->orderByDesc('effective_at')->orderByDesc('id')->cursor() as $credit) {
                            $points = min($remaining, (int) $credit->points);
                            $uuid = self::PREFIX.substr(str_replace('-', '', (string) Str::uuid()), -12);
                            DB::table('loyalty_point_lots')->insert([
                                'public_id' => $uuid, 'tenant_id' => $account->tenant_id, 'loyalty_account_id' => $account->id,
                                'source_transaction_id' => $credit->id, 'program_version_id' => $credit->program_version_id,
                                'original_points' => $credit->points, 'remaining_points' => $points, 'reserved_points' => 0,
                                'earned_at' => $credit->effective_at ?? $credit->created_at ?? now(), 'expires_at' => $credit->expires_at,
                                'status' => 1, 'lock_version' => 0, 'created_at' => $credit->created_at ?? now(), 'updated_at' => now(),
                            ]);
                            $remaining -= $points;
                            if ($remaining === 0) {
                                break;
                            }
                        }
                    }, 3);
                }
            });
    }

    public function down(): void
    {
        DB::table('loyalty_point_lots')->where('public_id', 'like', self::PREFIX.'%')
            ->where('lock_version', 0)->delete();
    }
};
