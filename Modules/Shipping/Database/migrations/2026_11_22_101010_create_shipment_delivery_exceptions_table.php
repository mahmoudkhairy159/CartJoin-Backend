<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_delivery_exceptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->unsignedTinyInteger('state');
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->unsignedSmallInteger('carrier_state')->nullable();
            $table->unsignedSmallInteger('reason_code')->nullable();
            $table->text('reason')->nullable();
            $table->unsignedBigInteger('reported_by_id')->nullable();
            $table->timestamp('occurred_at', 3);
            $table->char('source_key', 64);
            $table->timestamp('acknowledged_at')->nullable();
            $table->uuid('acknowledgment_key')->nullable();
            $table->unsignedBigInteger('acknowledged_by_id')->nullable();
            $table->text('acknowledgment_reason')->nullable();
            $table->timestamp('cleared_at')->nullable();
            $table->timestamps();
            $table->unique(['shipment_id', 'source_key'], 'delivery_exception_source_unique');
            $table->unique(['shipment_id', 'acknowledgment_key'], 'delivery_exception_ack_unique');
            $table->index(['shipment_id', 'occurred_at', 'id'], 'delivery_exception_timeline');
            $table->index(['tenant_id', 'cleared_at'], 'delivery_exception_tenant_open');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_delivery_exceptions');
    }
};
