<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bosta_bookings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->foreignId('provider_id')->constrained('shipping_providers');
            $table->unsignedBigInteger('binding_id');
            $table->unsignedBigInteger('actor_id');
            $table->uuid('reference')->unique();
            $table->string('district_id', 80);
            $table->string('parcel_size', 15);
            $table->string('seal_fingerprint', 64);
            $table->decimal('cod_due', 10, 2);
            $table->unsignedTinyInteger('is_test')->default(1);
            $table->unsignedTinyInteger('status');
            $table->string('delivery_id', 90)->nullable();
            $table->string('tracking_number', 90)->nullable();
            $table->string('label_path')->nullable();
            $table->unsignedTinyInteger('label_attempts')->default(0);
            $table->timestamp('label_attempted_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'shipment_id']);
            $table->unique(['binding_id', 'delivery_id']);
            $table->index(['status', 'updated_at']);
        });

        Schema::create('bosta_booking_observations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('bosta_booking_id')->constrained()->cascadeOnDelete();
            $table->string('event_key', 64);
            $table->unsignedSmallInteger('carrier_state');
            $table->unsignedTinyInteger('corroborated');
            $table->unsignedSmallInteger('exception_code')->nullable();
            $table->decimal('cod_collected', 10, 2)->nullable();
            $table->decimal('cod_reported', 10, 2)->nullable();
            $table->timestamp('occurred_at', 3);
            $table->timestamps();
            $table->unique(['bosta_booking_id', 'event_key'], 'bosta_booking_event_key');
            $table->index(['bosta_booking_id', 'corroborated', 'occurred_at', 'id'], 'bosta_booking_observation_latest');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bosta_booking_observations');
        Schema::dropIfExists('bosta_bookings');
    }
};
