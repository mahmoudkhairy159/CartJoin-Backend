<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            // 079-multi-vendor-checkout: nullable — a checkout-originated
            // payment now targets the umbrella invoice_id below, never a
            // single order (one payment can cover N vendor-split orders).
            // Retained for any payment path that still targets one order
            // directly.
            $table->unsignedBigInteger('order_id')->nullable();
            // No FK constraint declared here — `invoices` does not exist yet
            // at this point in config('modules.module_order') (Payment runs
            // before Invoice); the constraint is added in Invoice's own
            // create_invoices_table migration once both tables exist.
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->unsignedBigInteger('payment_intent_id')->nullable();
            $table->string('provider');
            $table->string('provider_transaction_id')->nullable();
            $table->decimal('amount', 12, 2);
            $table->unsignedBigInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');
            // Extended beyond the original 5 values to support manual/offline
            // capture flows: awaiting_confirmation (customer submitted proof),
            // pending_approval (queued for admin review).
            $table->enum('status', ['pending', 'awaiting_confirmation', 'pending_approval', 'paid', 'failed', 'refunded', 'partial_refund'])->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->json('metadata')->nullable();
            $table->decimal('refunded_amount', 12, 2)->default(0);
            $table->timestamp('refunded_at')->nullable();
            $table->string('proof_path')->nullable();
            $table->nullableMorphs('confirmed_by');
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->foreign('order_id')->references('id')->on('orders')->onDelete('restrict');
            $table->foreign('payment_intent_id')->references('id')->on('payment_intents')->onDelete('restrict');

            // NULLs are treated as distinct by every targeted engine's UNIQUE
            // index, so manual/zero-total payments (no provider reference)
            // freely coexist alongside unique real provider references.
            $table->unique(['provider', 'provider_transaction_id']);
            $table->index(['tenant_id', 'order_id']);
            $table->index(['tenant_id', 'invoice_id', 'status']);
            $table->index(['tenant_id', 'created_at'], 'payments_tenant_created_idx');
            $table->index('created_at', 'payments_admin_created_idx');
            $table->index(['tenant_id', 'status', 'created_at'], 'payments_tenant_status_created_idx');
            // Reporting: captured-revenue / settlement queries filter on
            // status and range on paid_at within a tenant.
            $table->index(['tenant_id', 'status', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
