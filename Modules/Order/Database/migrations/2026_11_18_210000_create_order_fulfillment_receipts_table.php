<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('orders', ['id', 'tenant_id'], 'unique')) {
            Schema::table('orders', fn (Blueprint $table) => $table->unique(['id', 'tenant_id'], 'orders_fulfillment_owner_unique'));
        }
        Schema::create('order_fulfillment_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedTinyInteger('target_status')->comment('3=processing,4=shipped,5=delivered');
            // Opaque producer identifiers: Order does not depend on Shipping tables.
            $table->unsignedBigInteger('manifest_reference');
            $table->unsignedInteger('manifest_revision');
            $table->char('proof_hash', 64);
            $table->char('items_hash', 64);
            $table->json('quantity_snapshot');
            $table->unsignedTinyInteger('is_test')->default(0);
            $table->timestamp('occurred_at')->nullable();
            $table->timestamp('recorded_at');
            $table->unique(['tenant_id', 'order_id', 'target_status'], 'order_fulfillment_phase_unique');
            $table->unique(['id', 'tenant_id', 'order_id'], 'order_fulfillment_receipt_owner_unique');
            $table->foreign(['order_id', 'tenant_id'], 'order_fulfillment_order_fk')
                ->references(['id', 'tenant_id'])->on('orders')->restrictOnDelete();
        });
        Schema::table('order_status_history', function (Blueprint $table): void {
            $table->unsignedBigInteger('fulfillment_receipt_id')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->unsignedTinyInteger('is_test')->default(0);
            $table->foreign(['fulfillment_receipt_id', 'tenant_id', 'order_id'], 'order_history_fulfillment_owner_fk')
                ->references(['id', 'tenant_id', 'order_id'])->on('order_fulfillment_receipts')->restrictOnDelete();
            $table->unique('fulfillment_receipt_id', 'order_history_fulfillment_unique');
        });
    }

    public function down(): void
    {
        Schema::table('order_status_history', function (Blueprint $table): void {
            $table->dropForeign(Schema::getConnection()->getDriverName() === 'sqlite'
                ? ['fulfillment_receipt_id', 'tenant_id', 'order_id'] : 'order_history_fulfillment_owner_fk');
            $table->dropUnique('order_history_fulfillment_unique');
            $table->dropColumn(['fulfillment_receipt_id', 'occurred_at', 'is_test']);
        });
        Schema::dropIfExists('order_fulfillment_receipts');
        // Retain the producer ownership index: other modules may now reference it.
    }
};
