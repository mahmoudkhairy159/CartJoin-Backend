<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * DATA-002: payment_intents.order_id, payments.order_id, and
 * payments.payment_intent_id were left unconstrained while tenant/currency
 * relations on the same tables were enforced — proving relational
 * enforcement was intended but incomplete. Orders are never hard-deleted in
 * this platform (no destructive order-delete flow exists), and financial
 * rows must survive as audit history, so both relations use RESTRICT.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Guard against any pre-existing orphan rows blocking the ALTER —
        // none are expected in a working system, but a broken reference is
        // exactly the defect this migration closes, so it must not be
        // silently left behind under the new constraint.
        DB::table('payment_intents')
            ->whereNotIn('order_id', DB::table('orders')->select('id'))
            ->delete();

        DB::table('payments')
            ->whereNotIn('order_id', DB::table('orders')->select('id'))
            ->delete();

        DB::table('payments')
            ->whereNotNull('payment_intent_id')
            ->whereNotIn('payment_intent_id', DB::table('payment_intents')->select('id'))
            ->update(['payment_intent_id' => null]);

        Schema::table('payment_intents', function (Blueprint $table) {
            $table->foreign('order_id')->references('id')->on('orders')->onDelete('restrict');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreign('order_id')->references('id')->on('orders')->onDelete('restrict');
            $table->foreign('payment_intent_id')->references('id')->on('payment_intents')->onDelete('restrict');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['order_id']);
            $table->dropForeign(['payment_intent_id']);
        });

        Schema::table('payment_intents', function (Blueprint $table) {
            $table->dropForeign(['order_id']);
        });
    }
};
