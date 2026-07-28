<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * REQ-030-005 (MEDIUM) — drop the dead `vendors.name` column.
 *
 * The base `vendors.name` column is never written: it is absent from the
 * `Vendor` model's `$fillable`, never set by `VendorService::createOne`
 * (which derives the slug from the translated name but stores the name only on
 * `vendor_translations`), and is not documented in the module's schema table.
 * The translatable name lives correctly on `vendor_translations` and is
 * unchanged by this migration.
 *
 * `down()` re-adds the column nullable: there was no meaningful data to
 * restore (the column was dead), and a nullable restore keeps the rollback
 * safe even if rows were inserted between `up()` and `down()` (Constitution
 * Principle V — every migration has a working `down()`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            if (Schema::hasColumn('vendors', 'name')) {
                $table->dropColumn('name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            if (! Schema::hasColumn('vendors', 'name')) {
                // Nullable: the column was dead before the drop, so there is no
                // data to restore; nullable avoids a NOT NULL violation on any
                // row that exists at rollback time.
                $table->string('name')->nullable()->after('id');
            }
        });
    }
};
