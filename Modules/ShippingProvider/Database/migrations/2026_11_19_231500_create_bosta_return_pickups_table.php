<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bosta_return_pickups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('return_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('outbound_booking_id');
            $table->unsignedBigInteger('binding_id');
            $table->unsignedBigInteger('actor_id');
            $table->uuid('reference')->unique();
            $table->unsignedTinyInteger('status');
            $table->string('delivery_id', 90)->nullable();
            $table->string('tracking_number', 90)->nullable();
            $table->unsignedBigInteger('return_shipment_id')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'return_id']);
            $table->unique(['binding_id', 'delivery_id'], 'bosta_return_delivery_unique');
            $table->index(['status', 'updated_at']);
        });

        Schema::create('bosta_return_pickup_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('bosta_return_pickup_id')->constrained()->cascadeOnDelete();
            $table->string('event_key', 64);
            $table->unsignedSmallInteger('carrier_state');
            $table->unsignedSmallInteger('exception_code')->nullable();
            $table->timestamp('occurred_at', 3);
            $table->timestamp('recorded_at');
            $table->unique(['bosta_return_pickup_id', 'event_key'], 'bosta_return_event_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bosta_return_pickup_events');
        Schema::dropIfExists('bosta_return_pickups');
    }
};
