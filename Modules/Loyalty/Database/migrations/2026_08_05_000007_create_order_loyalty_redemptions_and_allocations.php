<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tracks consumed loyalty redemptions per order, and their item/vendor monetary
 * + points allocations. Enables deterministic partial refunds and settlement
 * funding attribution. All status fields are positive tinyInteger enums.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_loyalty_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id'); // soft ref to orders
            $table->foreignId('loyalty_account_id')->constrained('loyalty_accounts')->cascadeOnDelete();
            $table->foreignId('reservation_id')->constrained('loyalty_redemption_reservations')->restrictOnDelete();
            $table->foreignId('redemption_transaction_id')->nullable()->constrained('loyalty_transactions')->restrictOnDelete();
            $table->foreignId('program_version_id')->nullable(); // soft ref
            $table->foreignId('currency_id')->nullable()->constrained('currencies')->restrictOnDelete();
            $table->bigInteger('points');
            $table->unsignedBigInteger('value_minor')->default(0);
            $table->bigInteger('restored_points')->default(0);
            $table->unsignedBigInteger('restored_value_minor')->default(0);
            $table->tinyInteger('status')->unsigned()->default(1); // OrderRedemptionStatus
            $table->timestamps();

            // Short name: default auto-name exceeds MySQL's 64-char identifier limit.
            $table->unique(
                ['tenant_id', 'order_id', 'reservation_id'],
                'olr_tenant_order_res_uq'
            );
            $table->index(['tenant_id', 'loyalty_account_id']);
            $table->index(['tenant_id', 'order_id']);
        });

        Schema::create('order_loyalty_redemption_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            // Short FK name: default auto-name exceeds MySQL's 64-char identifier limit.
            $table->unsignedBigInteger('order_loyalty_redemption_id');
            $table->foreign('order_loyalty_redemption_id', 'olra_redemption_fk')
                ->references('id')
                ->on('order_loyalty_redemptions')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('order_item_id'); // soft ref
            $table->unsignedBigInteger('vendor_id')->nullable(); // soft ref
            $table->bigInteger('points');
            $table->unsignedBigInteger('value_minor')->default(0);
            $table->bigInteger('restored_points')->default(0);
            $table->unsignedBigInteger('restored_value_minor')->default(0);
            $table->unsignedInteger('original_quantity')->default(1);
            $table->unsignedInteger('restored_quantity')->default(0);
            $table->unsignedInteger('allocation_order');
            $table->timestamps();

            $table->unique(
                ['order_loyalty_redemption_id', 'order_item_id'],
                'olra_redemption_item_uq'
            );
            // Short names: table + columns push default auto-names over MySQL's 64-char limit.
            $table->index(['tenant_id', 'order_item_id'], 'olra_tenant_item_idx');
            $table->index(['tenant_id', 'vendor_id'], 'olra_tenant_vendor_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_loyalty_redemption_allocations');
        Schema::dropIfExists('order_loyalty_redemptions');
    }
};
