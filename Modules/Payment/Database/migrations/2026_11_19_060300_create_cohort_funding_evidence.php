<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->unique(['id', 'tenant_id'], 'payments_cohort_owner_unique'));
        Schema::create('cohort_payment_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('payment_id');
            // Invoice migrates after Payment. Ownership is frozen here and rechecked by the read port.
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('payment_intent_id')->nullable();
            $table->unsignedBigInteger('currency_id');
            $table->decimal('captured_amount', 10, 2)->nullable();
            $table->tinyInteger('captured')->default(0);
            $table->tinyInteger('is_test')->default(0);
            $table->tinyInteger('source_valid')->default(0);
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('observed_at');
            $table->timestamp('captured_observed_at')->nullable();
            $table->unique('payment_id');
            $table->foreign(['payment_id', 'tenant_id'], 'cohort_payment_owner_fk')->references(['id', 'tenant_id'])->on('payments')->cascadeOnDelete();
            $table->index(['tenant_id', 'invoice_id']);
            $table->index(['tenant_id', 'order_id']);
        });
        Schema::create('cohort_order_funding_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->unsignedBigInteger('currency_id');
            $table->decimal('grand_total', 10, 2);
            $table->tinyInteger('source_valid')->default(0);
            $table->decimal('wallet_total', 10, 2);
            $table->decimal('gift_card_total', 10, 2);
            $table->decimal('loyalty_discount_total', 10, 2);
            $table->timestamp('settled_at');
            $table->timestamp('internal_committed_at')->nullable();
            $table->timestamp('observed_at');
            $table->unique('order_id');
            $table->foreign(['order_id', 'tenant_id'], 'cohort_order_funding_owner_fk')->references(['id', 'tenant_id'])->on('orders')->cascadeOnDelete();
            $table->index(['tenant_id', 'invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cohort_order_funding_evidence');
        Schema::dropIfExists('cohort_payment_evidence');
        Schema::table('payments', fn (Blueprint $table) => $table->dropUnique('payments_cohort_owner_unique'));
    }
};
