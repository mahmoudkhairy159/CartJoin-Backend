<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->unique(['id', 'tenant_id'], 'orders_packing_owner_unique');
        });
        Schema::table('order_items', function (Blueprint $table): void {
            $table->unique(['id', 'tenant_id', 'order_id'], 'order_items_packing_owner_unique');
        });
        Schema::table('shipments', function (Blueprint $table): void {
            $table->unique(['id', 'tenant_id', 'order_id'], 'shipments_packing_owner_unique');
            $table->timestamp('voided_at')->nullable();
            $table->text('voided_reason')->nullable();
        });
        Schema::create('shipment_fulfillment_manifests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedTinyInteger('status')->default(1)->comment('1=draft,2=sealed');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('sealed_revision')->nullable();
            $table->string('sealed_fingerprint', 64)->nullable();
            $table->json('sealed_snapshot')->nullable();
            $table->timestamp('sealed_at')->nullable();
            $table->unsignedTinyInteger('sealed_by_type')->nullable();
            $table->unsignedBigInteger('sealed_by_id')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'order_id'], 'packing_order_unique');
            $table->unique(['id', 'tenant_id', 'order_id'], 'packing_owner_unique');
            $table->foreign(['order_id', 'tenant_id'], 'packing_order_owner_fk')
                ->references(['id', 'tenant_id'])->on('orders')->restrictOnDelete();
        });
        Schema::create('shipment_item_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('manifest_id');
            $table->unsignedBigInteger('shipment_id');
            $table->unsignedBigInteger('order_item_id');
            $table->unsignedInteger('quantity');
            $table->timestamps();
            $table->unique(['manifest_id', 'shipment_id', 'order_item_id'], 'packing_parcel_item_unique');
            $table->foreign(['manifest_id', 'tenant_id', 'order_id'], 'packing_allocation_manifest_fk')
                ->references(['id', 'tenant_id', 'order_id'])->on('shipment_fulfillment_manifests')->restrictOnDelete();
            $table->foreign(['shipment_id', 'tenant_id', 'order_id'], 'packing_allocation_parcel_fk')
                ->references(['id', 'tenant_id', 'order_id'])->on('shipments')->restrictOnDelete();
            $table->foreign(['order_item_id', 'tenant_id', 'order_id'], 'packing_allocation_item_fk')
                ->references(['id', 'tenant_id', 'order_id'])->on('order_items')->restrictOnDelete();
        });
        Schema::create('shipment_fulfillment_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('manifest_id');
            $table->unsignedTinyInteger('action')->comment('1=saved,2=sealed,3=reopened,4=parcel_voided');
            $table->unsignedTinyInteger('actor_type');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->unsignedInteger('result_revision');
            $table->uuid('idempotency_key');
            $table->string('payload_hash', 64);
            $table->json('snapshot');
            $table->text('message');
            $table->timestamp('occurred_at');
            $table->unique(['manifest_id', 'idempotency_key'], 'packing_request_unique');
            $table->unique(['manifest_id', 'result_revision'], 'packing_revision_unique');
            $table->foreign(['manifest_id', 'tenant_id', 'order_id'], 'packing_event_owner_fk')
                ->references(['id', 'tenant_id', 'order_id'])->on('shipment_fulfillment_manifests')->restrictOnDelete();
            $table->index(['tenant_id', 'order_id', 'id'], 'packing_history_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_fulfillment_events');
        Schema::dropIfExists('shipment_item_allocations');
        Schema::dropIfExists('shipment_fulfillment_manifests');
        Schema::table('shipments', function (Blueprint $table): void {
            $table->dropUnique('shipments_packing_owner_unique');
            $table->dropColumn(['voided_at', 'voided_reason']);
        });
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropUnique('order_items_packing_owner_unique');
        });
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique('orders_packing_owner_unique');
        });
    }
};
