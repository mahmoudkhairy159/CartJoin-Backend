<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_intent_order_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('payment_intent_id')->constrained('payment_intents')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->decimal('external_amount', 10, 2);
            $table->decimal('wallet_amount', 10, 2);
            $table->decimal('gift_card_amount', 10, 2);
            $table->timestamps();
            $table->unique(['payment_intent_id', 'order_id'], 'payment_attempt_order_unique');
            $table->index(['tenant_id', 'order_id', 'payment_intent_id'], 'payment_attempt_order_scope');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_intent_order_allocations');
    }
};
