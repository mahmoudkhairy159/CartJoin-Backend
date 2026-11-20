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
        Schema::table('settlement_payment_evidence', function (Blueprint $table): void {
            $table->dateTime('ledger_effective_at')->nullable();
        });

        DB::table('settlement_payment_evidence')->update(['ledger_effective_at' => DB::raw(<<<'SQL'
            CASE
                WHEN kind = 4 THEN COALESCE((
                    SELECT p.paid_at FROM payments p WHERE p.id = settlement_payment_evidence.payment_id
                        AND p.tenant_id = settlement_payment_evidence.tenant_id AND p.currency_id = settlement_payment_evidence.currency_id
                ), effective_at)
                WHEN kind IN (5, 6) THEN COALESCE((
                    SELECT r.settled_at FROM refunds r WHERE r.id = settlement_payment_evidence.refund_id
                        AND r.tenant_id = settlement_payment_evidence.tenant_id AND r.order_id = settlement_payment_evidence.order_id
                ), effective_at)
                ELSE effective_at
            END
            SQL)]);

        Schema::table('settlement_payment_evidence', function (Blueprint $table): void {
            $table->dateTime('ledger_effective_at')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('settlement_payment_evidence', fn (Blueprint $table) => $table->dropColumn('ledger_effective_at'));
    }
};
