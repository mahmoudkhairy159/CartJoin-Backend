<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cart_gift_card_applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('cart_id');
            $table->foreignId('gift_card_id')->constrained('gift_cards')->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->decimal('requested_amount', 10, 2);
            $table->timestamps();
            // Short name: default auto-name exceeds MySQL's 64-char identifier limit.
            $table->unique(
                ['tenant_id', 'cart_id', 'gift_card_id'],
                'cgca_tenant_cart_card_uq'
            );
            $table->index(['tenant_id', 'cart_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_gift_card_applications');
    }
};
