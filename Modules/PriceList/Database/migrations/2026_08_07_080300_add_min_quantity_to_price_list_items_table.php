<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the `min_quantity` threshold to `price_list_items`.
 *
 * `documentation/modules/price-list.md`'s MVP acceptance criterion demands
 * "`min_quantity` honored per line" — the column was missing from the original
 * migration, so an override always applied regardless of cart-line quantity.
 * Defaults to 1 so existing/seeded items keep their pre-migration behaviour
 * (the threshold is always met for a single-unit line).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_list_items', function (Blueprint $table) {
            $table->unsignedInteger('min_quantity')->nullable()->default(1)->after('price');
        });
    }

    public function down(): void
    {
        Schema::table('price_list_items', function (Blueprint $table) {
            $table->dropColumn('min_quantity');
        });
    }
};
