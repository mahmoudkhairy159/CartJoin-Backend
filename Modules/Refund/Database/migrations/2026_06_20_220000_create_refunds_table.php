<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->unsignedBigInteger('order_id');
            $table->string('provider_refund_id')->nullable();
            $table->decimal('amount', 12, 2);
            $table->unsignedBigInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');
            $table->string('reason')->nullable();
            $table->text('failure_reason')->nullable();
            // RefundStatus int-backed enum: 1=pending, 2=manual_pending, 3=succeeded, 4=failed
            $table->unsignedTinyInteger('status')->default(1);
            // RefundDestination int-backed enum: 1=original_payment, 2=wallet
            $table->unsignedTinyInteger('destination')->default(1);
            $table->timestamp('settled_at')->nullable();
            $table->nullableMorphs('settled_by');
            $table->timestamp('withdrawn_at')->nullable();
            $table->nullableMorphs('withdrawn_by', 'refunds_withdrawn_by_index');
            $table->nullableMorphs('initiated_by');
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            // Financial ledger integrity: a Payment/Order still referenced by
            // a Refund cannot be removed out from under it. payment_id stays
            // nullable — a refund can exist before its payment leg is fully
            // resolved — but the FK still enforces integrity for any
            // non-null value.
            $table->foreign('payment_id', 'refunds_payment_fk')
                ->references('id')->on('payments')
                ->restrictOnDelete();
            $table->foreign('order_id', 'refunds_order_fk')
                ->references('id')->on('orders')
                ->restrictOnDelete();

            $table->index(['tenant_id', 'order_id']);
            $table->index('payment_id');
            $table->index(['payment_id', 'status'], 'refunds_payment_id_status_index');
            $table->index(['tenant_id', 'destination', 'status'], 'refunds_tenant_destination_status_index');
            $table->index(['tenant_id', 'created_at'], 'refunds_tenant_created_idx');
            $table->index('created_at', 'refunds_admin_created_idx');
            $table->index(['tenant_id', 'status', 'created_at'], 'refunds_tenant_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
