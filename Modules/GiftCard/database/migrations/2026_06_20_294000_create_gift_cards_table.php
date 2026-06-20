<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_cards', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->string('code');
            $table->enum('type', ['purchased', 'store_credit', 'promotional'])->default('purchased');

            $table->decimal('initial_balance', 12, 2)->default(0);
            $table->decimal('current_balance', 12, 2)->default(0);
            $table->unsignedBigInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');

            $table->enum('status', ['active', 'depleted', 'expired', 'cancelled'])->default('active');

            // Soft references — keep snapshot integrity
            $table->unsignedBigInteger('purchaser_user_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();

            $table->string('recipient_email')->nullable();
            $table->string('recipient_name')->nullable();
            $table->text('gift_message')->nullable();

            $table->timestamp('expires_at')->nullable();

            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_cards');
    }
};
