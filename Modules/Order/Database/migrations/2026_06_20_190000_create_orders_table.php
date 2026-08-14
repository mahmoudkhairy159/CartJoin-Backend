<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');

            $table->string('order_number');

            $table->enum('status', [
                'pending',
                'confirmed',
                'processing',
                'shipped',
                'delivered',
                'cancelled',
                'refund_requested',
                'refunded',
            ])->default('pending');

            $table->unsignedBigInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');

            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount_total', 12, 2)->default(0);

            $table->unsignedBigInteger('coupon_id')->nullable();
            $table->string('coupon_code')->nullable();
            $table->decimal('coupon_discount', 12, 2)->default(0);

            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('shipping_total', 12, 2)->default(0);
            $table->decimal('grand_total', 12, 2)->default(0);
            $table->decimal('refunded_total', 12, 2)->default(0);

            // T022 — tender breakdown: payable_total is the pre-tender payable
            // amount; gift_card_total + wallet_total + external_payment_due
            // must always sum to it. grand_total keeps its paid-by-customer meaning.
            $table->decimal('payable_total', 10, 2);
            $table->decimal('gift_card_total', 10, 2)->default(0);
            $table->decimal('wallet_total', 10, 2)->default(0);
            $table->decimal('external_payment_due', 10, 2)->default(0);

            $table->enum('payment_status', [
                'pending',
                'awaiting_confirmation',
                'pending_approval',
                'paid',
                'failed',
                'refunded',
                'partial_refund',
            ])->default('pending');
            $table->timestamp('paid_at')->nullable();

            $table->enum('shipping_status', [
                'pending',
                'processing',
                'shipped',
                'delivered',
                'returned',
            ])->default('pending');

            $table->text('notes')->nullable();
            $table->string('idempotency_key', 255)->nullable();
            $table->timestamp('placed_at')->nullable();

            $table->timestamps();

            $table->unique(['tenant_id', 'order_number']);
            $table->unique(['tenant_id', 'idempotency_key'], 'orders_tenant_idempotency_unique');
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'user_id']);
            $table->index(['tenant_id', 'payment_status']);
            $table->index(['tenant_id', 'shipping_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
