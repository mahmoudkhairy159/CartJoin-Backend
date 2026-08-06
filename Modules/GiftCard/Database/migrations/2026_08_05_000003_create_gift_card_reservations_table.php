<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_card_reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('gift_card_id')->constrained('gift_cards')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->unsignedBigInteger('cart_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->decimal('amount', 10, 2);
            $table->tinyInteger('status')->default(1);
            $table->string('idempotency_key');
            $table->foreignId('consumption_transaction_id')->nullable()->constrained('gift_card_transactions')->restrictOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'idempotency_key']);
            // Short name: keep headroom under MySQL's 64-char identifier limit.
            $table->index(
                ['tenant_id', 'gift_card_id', 'status'],
                'gcr_tenant_card_status_idx'
            );
            $table->index(['tenant_id', 'status', 'expires_at']);
            $table->index(['tenant_id', 'order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_card_reservations');
    }
};
