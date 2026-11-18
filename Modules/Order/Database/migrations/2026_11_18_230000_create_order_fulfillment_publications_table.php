<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_fulfillment_publications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('receipt_id');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->uuid('lease_token')->nullable();
            $table->timestamp('lease_until')->nullable();
            $table->timestamp('status_published_at')->nullable();
            $table->timestamp('delivery_published_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('last_error_class', 180)->nullable();
            $table->timestamps();
            $table->unique('receipt_id', 'order_fulfillment_publication_unique');
            $table->index(['tenant_id', 'completed_at', 'available_at', 'id'], 'order_fulfillment_publication_due');
            $table->foreign(['receipt_id', 'tenant_id', 'order_id'], 'order_fulfillment_publication_owner_fk')
                ->references(['id', 'tenant_id', 'order_id'])->on('order_fulfillment_receipts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_fulfillment_publications');
    }
};
