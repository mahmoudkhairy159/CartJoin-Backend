<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_wallet_payments', function (Blueprint $table): void {
            $table->unsignedTinyInteger('wallet_allocation_version')->default(1);
            $table->decimal('shipping_allocated_amount', 10, 2)->default('0.00');
            $table->decimal('shipping_restored_amount', 10, 2)->default('0.00');
        });
        Schema::create('wallet_refund_effects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('refund_id');
            $table->foreignId('wallet_account_id')->constrained('wallet_accounts')->restrictOnDelete();
            $table->foreignId('wallet_ledger_entry_id')->constrained('wallet_ledger_entries')->restrictOnDelete();
            $table->foreignId('order_wallet_payment_id')->nullable()->constrained('order_wallet_payments')->restrictOnDelete();
            $table->unsignedBigInteger('order_item_id')->nullable();
            $table->string('component_key', 80);
            $table->decimal('amount', 10, 2);
            $table->timestamp('created_at');
            $table->unique(['tenant_id', 'refund_id', 'component_key'], 'wallet_refund_effect_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_refund_effects');
        Schema::table('order_wallet_payments', fn (Blueprint $table) => $table->dropColumn([
            'wallet_allocation_version', 'shipping_allocated_amount', 'shipping_restored_amount',
        ]));
    }
};
