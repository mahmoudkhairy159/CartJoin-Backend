<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('order_id');
            // Soft ref to vendors (no FK) so vendor deletion preserves shipment history.
            $table->unsignedBigInteger('vendor_id')->nullable();

            // tinyInt backed by the ShipmentStatus enum (PHP native enum).
            // 1=pending, 2=picked, 3=packed, 4=dispatched, 5=in_transit,
            // 6=delivered, 7=returned (see App/Enums/ShipmentStatus).
            $table->unsignedTinyInteger('status')->default(1);

            $table->string('carrier')->nullable();
            $table->string('tracking_number')->nullable();
            $table->string('tracking_url')->nullable();
            $table->unsignedBigInteger('shipping_method_id')->nullable();

            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();

            $table->nullableMorphs('created_by');

            $table->timestamps();

            $table->index(['tenant_id', 'order_id']);
            $table->index(['tenant_id', 'created_at'], 'shipments_tenant_created_idx');
            $table->index('created_at', 'shipments_admin_created_idx');
            $table->index(['tenant_id', 'status', 'created_at'], 'shipments_tenant_status_created_idx');
            $table->index(['tenant_id', 'vendor_id', 'created_at'], 'shipments_tenant_vendor_created_idx');
            $table->index(['tenant_id', 'vendor_id', 'status', 'created_at'], 'shipments_tenant_vendor_status_created_idx');
            $table->index('tracking_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
