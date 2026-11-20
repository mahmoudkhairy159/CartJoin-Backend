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
        Schema::create('gift_card_refund_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('refund_id')->constrained('refunds')->restrictOnDelete();
            $table->foreignId('order_gift_card_redemption_id')->constrained('order_gift_card_redemptions', indexName: 'gc_refund_redemption_fk')->restrictOnDelete();
            $table->foreignId('credit_transaction_id')->constrained('gift_card_transactions', indexName: 'gc_refund_credit_fk')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['tenant_id', 'refund_id', 'order_gift_card_redemption_id'], 'gc_refund_leg_unique');
            $table->unique('credit_transaction_id', 'gc_refund_credit_unique');
        });

        // Project only whole refunds whose committed legacy credit key and
        // original redemption prove each link. Reconciliation retains unknowns.
        DB::table('refunds')->where('status', 3)->where('funding_rail', 3)->orderBy('id')
            ->chunkById(250, function ($refunds): void {
                foreach ($refunds as $refund) {
                    $this->backfill($refund);
                }
            });
    }

    private function backfill(object $refund): void
    {
        $credits = DB::table('gift_card_transactions')->where('tenant_id', $refund->tenant_id)
            ->where('currency_id', $refund->currency_id)->where('entry_type', 4)
            ->where('source_event_key', 'like', 'refund:'.$refund->id.':%')->get();
        $rows = [];
        $total = '0.00';
        foreach ($credits as $credit) {
            if (! preg_match('/^refund:'.(int) $refund->id.':([1-9][0-9]*)$/D', $credit->source_event_key, $match)
                || $credit->idempotency_key !== 'restore:'.$credit->source_event_key
                || bccomp((string) $credit->amount, '0.00', 2) <= 0) {
                return;
            }

            $redemption = DB::table('order_gift_card_redemptions')->where('tenant_id', $refund->tenant_id)
                ->where('order_id', $refund->order_id)->where('currency_id', $refund->currency_id)
                ->where('gift_card_id', $credit->gift_card_id)->where('id', (int) $match[1])->first();
            if ($redemption === null || bccomp((string) $credit->amount, (string) $redemption->restored_amount, 2) > 0
                || bccomp((string) $credit->amount, (string) $redemption->amount_used, 2) > 0) {
                return;
            }

            $rows[] = [
                'tenant_id' => $refund->tenant_id,
                'refund_id' => $refund->id,
                'order_gift_card_redemption_id' => $redemption->id,
                'credit_transaction_id' => $credit->id,
                'currency_id' => $refund->currency_id,
                'amount' => $credit->amount,
                'created_at' => $credit->created_at,
            ];
            $total = bcadd($total, (string) $credit->amount, 2);
        }

        if ($rows !== [] && bccomp($total, (string) $refund->amount, 2) === 0) {
            DB::table('gift_card_refund_allocations')->insert($rows);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_card_refund_allocations');
    }
};
