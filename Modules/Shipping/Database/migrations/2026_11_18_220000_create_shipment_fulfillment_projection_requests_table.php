<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_fulfillment_projection_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('requested_generation')->default(1);
            $table->unsignedBigInteger('processed_generation')->default(0);
            $table->unsignedTinyInteger('state')->default(1)->comment('1=pending,2=blocked,3=complete,4=retry,5=attention');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->string('last_error_class', 180)->nullable();
            $table->json('blockers')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'order_id'], 'shipment_projection_order_unique');
            $table->index(['tenant_id', 'state', 'available_at', 'id'], 'shipment_projection_due_index');
            $table->foreign(['order_id', 'tenant_id'], 'shipment_projection_order_owner_fk')
                ->references(['id', 'tenant_id'])->on('orders')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_fulfillment_projection_requests');
    }
};
