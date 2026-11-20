<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_card_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('public_id');
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('name', 120);
            $table->decimal('amount', 10, 2);
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
            $table->unique(['tenant_id', 'public_id']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('gift_card_purchases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('public_id');
            $table->foreignId('gift_card_offer_id')->constrained()->restrictOnDelete();
            $table->foreignId('gift_card_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('idempotency_key', 120);
            $table->string('request_fingerprint', 64);
            $table->decimal('amount', 10, 2);
            $table->tinyInteger('status')->default(1);
            $table->timestamp('deliver_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('expires_at');
            $table->string('review_reason', 80)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'public_id']);
            $table->unique(['tenant_id', 'idempotency_key'], 'gift_card_purchase_idempotency');
            $table->unique(['tenant_id', 'invoice_id']);
            $table->unique(['tenant_id', 'order_item_id']);
            $table->unique(['tenant_id', 'gift_card_id']);
            $table->index(['tenant_id', 'user_id']);
            $table->index(['tenant_id', 'status', 'expires_at'], 'gift_card_purchase_due');
        });

        Schema::create('gift_card_purchase_reversals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('gift_card_purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('refund_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('source_key', 150);
            $table->string('kind', 30);
            $table->decimal('amount', 10, 2)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->text('evidence_reference')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'source_key'], 'gift_card_reversal_source');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_card_purchase_reversals');
        Schema::dropIfExists('gift_card_purchases');
        Schema::dropIfExists('gift_card_offers');
    }
};
