<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_card_transactions', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('gift_card_id');
            $table->foreign('gift_card_id')->references('id')->on('gift_cards')->onDelete('cascade');

            // 1=credit, 2=debit, 3=expiry_debit (legacy direction)
            $table->tinyInteger('type')->default(1);

            $table->decimal('amount', 12, 2)->default(0);
            $table->decimal('balance_after', 12, 2)->default(0);

            // Polymorphic reference (order, refund, adjustment, etc.)
            $table->nullableMorphs('reference');

            $table->string('notes')->nullable();

            // Append-only ledger
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'gift_card_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_card_transactions');
    }
};
