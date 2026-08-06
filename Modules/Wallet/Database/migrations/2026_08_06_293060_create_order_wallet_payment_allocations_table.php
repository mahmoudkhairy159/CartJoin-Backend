<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * T017 — order_wallet_payment_allocations (per-line/vendor funding and
 * restoration headroom). Depends on order_wallet_payments (T016).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_wallet_payment_allocations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('order_wallet_payment_id');
            $table->unsignedBigInteger('order_item_id');
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->decimal('allocated_amount', 10, 2);
            $table->decimal('restored_amount', 10, 2)->default('0.00');
            $table->unsignedInteger('allocation_rank');
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            // Short FK name: default auto-name is exactly 64 chars.
            $table->foreign('order_wallet_payment_id', 'owpa_payment_fk')
                ->references('id')
                ->on('order_wallet_payments')
                ->onDelete('restrict');

            $table->unique(['order_wallet_payment_id', 'order_item_id'], 'owpa_payment_item_unique');
            $table->index(['tenant_id', 'vendor_id'], 'owpa_tenant_vendor_index');
            $table->index(['tenant_id', 'order_item_id'], 'owpa_tenant_item_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_wallet_payment_allocations');
    }
};
