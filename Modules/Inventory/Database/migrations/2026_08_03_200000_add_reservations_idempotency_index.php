<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Supports InventoryService::reserve()'s idempotency lookup: before creating
     * a new ACTIVE reservation, the service checks for an existing ACTIVE row
     * for the same (referenceable_type, referenceable_id, variant_id) so a
     * retried checkout/webhook does not double-count reserved stock.
     *
     * The previous (referenceable_type, referenceable_id) index is superseded —
     * the new composite is a left-prefix match for the same equality lookups
     * AND covers the status/variant_id predicates, so the old one is dropped to
     * avoid redundant index maintenance.
     */
    public function up(): void
    {
        Schema::table('inventory_reservations', function (Blueprint $table) {
            // Drop the superseded index first (name is auto-generated from columns).
            $table->dropIndex(['referenceable_type', 'referenceable_id']);
        });

        Schema::table('inventory_reservations', function (Blueprint $table) {
            // Covers reserve()'s idempotency lookup (equality on all four) and
            // any "find reservations for this referenceable" query.
            $table->index(['referenceable_type', 'referenceable_id', 'status', 'variant_id'], 'reservations_referenceable_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_reservations', function (Blueprint $table) {
            $table->dropIndex('reservations_referenceable_status_idx');
        });

        Schema::table('inventory_reservations', function (Blueprint $table) {
            $table->index(['referenceable_type', 'referenceable_id']);
        });
    }
};
