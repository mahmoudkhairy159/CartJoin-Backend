<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds vendor_id to shipments for vendor-created shipments (vendor-admin
 * fulfilling their own sub-orders). The column is a soft reference (no FK)
 * to the vendors table so that a vendor deletion preserves shipment history.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('shipments')) {
            return;
        }

        Schema::table('shipments', function (Blueprint $table) {
            if (! Schema::hasColumn('shipments', 'vendor_id')) {
                $table->unsignedBigInteger('vendor_id')
                    ->nullable()
                    ->after('order_id');
            }

            // Composite index for the vendor-scoped list query.
            $table->index(['tenant_id', 'vendor_id']);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('shipments')) {
            return;
        }

        Schema::table('shipments', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'vendor_id']);

            if (Schema::hasColumn('shipments', 'vendor_id')) {
                $table->dropColumn('vendor_id');
            }
        });
    }
};
