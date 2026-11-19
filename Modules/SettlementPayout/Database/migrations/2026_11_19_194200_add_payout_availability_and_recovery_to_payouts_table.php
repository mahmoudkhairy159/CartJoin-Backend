<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payouts', function (Blueprint $table): void {
            $table->dateTime('available_at')->nullable();
            $table->unsignedInteger('attempt_number')->default(1);
            $table->unsignedBigInteger('replaces_payout_id')->nullable();
            // Paid attempts retain their slot. Only cancelled attempts release it.
            $table->unsignedBigInteger('live_settlement_id')->nullable()->virtualAs('case when status <> 6 then settlement_id end');
            $table->unique(['tenant_id', 'settlement_id', 'attempt_number'], 'payouts_settlement_attempt_unique');
            $table->unique(['tenant_id', 'replaces_payout_id'], 'payouts_replacement_unique');
            $table->unique(['tenant_id', 'live_settlement_id'], 'payouts_live_settlement_unique');
            $table->dropUnique('payouts_settlement_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('payouts')->whereNotNull('replaces_payout_id')->exists()) {
            throw new RuntimeException('The old payout schema cannot preserve recorded replacement attempts.');
        }

        Schema::table('payouts', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'settlement_id'], 'payouts_settlement_unique');
            $table->dropUnique('payouts_settlement_attempt_unique');
            $table->dropUnique('payouts_replacement_unique');
            $table->dropUnique('payouts_live_settlement_unique');
            $table->dropColumn(['available_at', 'attempt_number', 'replaces_payout_id', 'live_settlement_id']);
        });
    }
};
