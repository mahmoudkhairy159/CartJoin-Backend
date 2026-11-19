<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_fulfillment_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('shipment_id');
            $table->unsignedTinyInteger('source')->comment('1=authenticated carrier,2=store confirmation,3=vendor claim,4=legacy');
            // An opaque producer reference, not a foreign dependency on ShippingProvider.
            $table->string('source_reference', 160);
            $table->char('source_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedTinyInteger('status');
            $table->unsignedTinyInteger('is_test')->default(0);
            $table->unsignedTinyInteger('actor_type')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamp('recorded_at');
            $table->text('explanation')->nullable();
            $table->unique(['tenant_id', 'source', 'source_key'], 'shipment_evidence_source_unique');
            $table->index(['tenant_id', 'order_id', 'shipment_id', 'id'], 'shipment_evidence_order_index');
            $table->foreign(['shipment_id', 'tenant_id', 'order_id'], 'shipment_evidence_owner_fk')
                ->references(['id', 'tenant_id', 'order_id'])->on('shipments')->restrictOnDelete();
            $table->foreign(['order_id', 'tenant_id'], 'shipment_evidence_order_fk')
                ->references(['id', 'tenant_id'])->on('orders')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_fulfillment_evidence');
    }
};
