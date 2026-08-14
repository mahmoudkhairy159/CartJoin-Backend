<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_gift_card_redemptions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();

            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('gift_card_id');
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->restrictOnDelete();
            $table->foreignId('gift_card_transaction_id')->nullable()->constrained('gift_card_transactions')->restrictOnDelete();

            $table->decimal('amount_used', 10, 2)->default('0.00');
            $table->decimal('restored_amount', 10, 2)->default('0.00');
            $table->json('allocation_metadata')->nullable();

            $table->timestamps();

            $table->index('order_id');
            $table->index('gift_card_id');
            $table->unique(['order_id', 'gift_card_id']);
            $table->unique('gift_card_transaction_id');
            $table->index(['tenant_id', 'currency_id']);
            $table->index(['tenant_id', 'order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_gift_card_redemptions');
    }
};
