<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product-level returnability flag (REQ-053-011).
 *
 * Owned by OrderReturn rather than Product for the same reason Refund owns
 * `orders.refunded_total` and `order_items.refunded_qty`: the column exists
 * solely to serve this module's rule, and shipping it with the feature keeps
 * the two in one reviewable change. Defaults to true so every existing
 * product stays returnable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_returnable')->default(true)->after('is_featured');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('is_returnable');
        });
    }
};
