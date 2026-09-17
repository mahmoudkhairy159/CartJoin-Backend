<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * `weight_unit` was `NOT NULL DEFAULT 2` while every other dimension column
 * (`weight`, `width`, `height`, `depth`, `dimension_unit`) is nullable, even
 * though `StoreProductRequest`/`UpdateProductRequest` both validate it as
 * `nullable`. A vendor saving a product with no weight recorded at all (a
 * unit is meaningless without a weight) hit a hard 500 —
 * `SQLSTATE[23000]: Column 'weight_unit' cannot be null` — because Eloquent
 * inserts the validated `null` explicitly rather than omitting the column,
 * which bypasses the column default. Raw SQL avoids a doctrine/dbal
 * dependency for a plain column-attribute change.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `products` MODIFY `weight_unit` TINYINT UNSIGNED NULL DEFAULT NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `products` MODIFY `weight_unit` TINYINT UNSIGNED NOT NULL DEFAULT 2');
    }
};
