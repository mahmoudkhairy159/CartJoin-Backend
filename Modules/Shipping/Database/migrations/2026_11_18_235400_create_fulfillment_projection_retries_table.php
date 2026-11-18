<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_fulfillment_projection_retries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->uuid('idempotency_key');
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('actor_id');
            $table->text('reason');
            $table->timestamp('recorded_at');
            $table->unique(['tenant_id', 'order_id', 'idempotency_key'], 'fulfillment_retry_request_unique');
            $table->foreign(['order_id', 'tenant_id'], 'fulfillment_retry_order_fk')->references(['id', 'tenant_id'])->on('orders')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_fulfillment_projection_retries');
    }
};
