<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `weight_unit` was `NOT NULL DEFAULT 2` while every other dimension column
 * (`weight`, `width`, `height`, `depth`, `dimension_unit`) is nullable, even
 * though `StoreProductRequest`/`UpdateProductRequest` both validate it as
 * `nullable`. A vendor saving a product with no weight recorded at all (a
 * unit is meaningless without a weight) hit a hard 500 —
 * `SQLSTATE[23000]: Column 'weight_unit' cannot be null` — because Eloquent
 * inserts the validated `null` explicitly rather than omitting the column,
 * which bypasses the column default.
 *
 * `ALTER TABLE … MODIFY` is MySQL-only syntax. Issuing it unconditionally
 * aborted the whole migration run on the in-memory SQLite connection the test
 * suite uses (`SQLSTATE[HY000]: near "MODIFY": syntax error`), so *every*
 * feature test failed before its body ran. The raw statement is kept for
 * MySQL — it avoids a table rebuild on a large production table — and other
 * drivers go through the Schema builder, which Laravel 12 supports natively
 * without doctrine/dbal. Driver guard mirrors
 * `Modules/Wallet/.../add_wallet_financial_invariants.php`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `products` MODIFY `weight_unit` TINYINT UNSIGNED NULL DEFAULT NULL');

            return;
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->unsignedTinyInteger('weight_unit')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `products` MODIFY `weight_unit` TINYINT UNSIGNED NOT NULL DEFAULT 2');

            return;
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->unsignedTinyInteger('weight_unit')->nullable(false)->default(2)->change();
        });
    }
};
