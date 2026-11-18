<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_intents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            // 079-multi-vendor-checkout: nullable — a checkout-originated
            // intent now targets invoice_id below (one intent can cover N
            // vendor-split orders). No FK on invoice_id here — `invoices`
            // does not exist yet at this point in
            // config('modules.module_order'); added in Invoice's own
            // create_invoices_table migration once both tables exist.
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->string('provider');
            $table->string('provider_intent_id')->nullable();
            $table->decimal('amount', 12, 2);
            $table->unsignedBigInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');
            $table->enum('status', ['pending', 'requires_action', 'processing', 'succeeded', 'failed', 'cancelled'])->default('pending');
            $table->string('client_secret_reference')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->foreign('order_id')->references('id')->on('orders')->onDelete('restrict');

            $table->index(['tenant_id', 'order_id']);
            $table->index(['tenant_id', 'invoice_id']);
            $table->index(['provider', 'provider_intent_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_intents');
    }
};
