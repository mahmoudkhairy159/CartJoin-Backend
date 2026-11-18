<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_events', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('shipment_id');
            $table->foreign('shipment_id')->references('id')->on('shipments')->onDelete('cascade');

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            // 1=pending, 2=picked, 3=packed, 4=dispatched, 5=in_transit,
            // 6=delivered, 7=returned (see App/Enums/ShipmentStatus).
            $table->unsignedTinyInteger('status');
            $table->text('description')->nullable();
            $table->string('location')->nullable();
            $table->timestamp('occurred_at')->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index(['shipment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_events');
    }
};
