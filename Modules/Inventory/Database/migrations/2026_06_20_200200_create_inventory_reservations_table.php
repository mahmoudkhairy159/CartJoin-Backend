<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_reservations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('variant_id');
            $table->unsignedBigInteger('location_id');
            $table->string('referenceable_type');
            $table->unsignedBigInteger('referenceable_id');
            $table->integer('quantity');
            $table->timestamp('expires_at')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->foreign('location_id')->references('id')->on('inventory_locations')->onDelete('cascade');

            $table->index(['tenant_id', 'variant_id']);
            $table->index(['tenant_id', 'expires_at']);

            /**
             * Supports InventoryService::reserve()'s idempotency lookup: before creating
             * a new ACTIVE reservation, the service checks for an existing ACTIVE row
             * for the same (referenceable_type, referenceable_id, variant_id) so a
             * retried checkout/webhook does not double-count reserved stock. Also covers
             * any "find reservations for this referenceable" query.
             */
            $table->index(['referenceable_type', 'referenceable_id', 'status', 'variant_id'], 'reservations_referenceable_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_reservations');
    }
};
