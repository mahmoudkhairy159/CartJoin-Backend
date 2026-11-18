<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_webhook_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('provider_id')->constrained('shipping_providers')->restrictOnDelete();
            $table->foreignId('shipment_id')->constrained('shipments')->restrictOnDelete();
            $table->char('event_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedTinyInteger('status');
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->unique(['tenant_id', 'provider_id', 'event_key'], 'shipping_receipt_event_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_webhook_receipts');
    }
};
