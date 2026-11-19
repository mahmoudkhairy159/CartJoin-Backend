<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const REPAIR_STATE = 'price_list_min_quantity_repair_state';

    public function up(): void
    {
        $hasColumn = Schema::hasColumn('price_list_items', 'min_quantity');

        if (! Schema::hasTable(self::REPAIR_STATE)) {
            Schema::create(self::REPAIR_STATE, function (Blueprint $table): void {
                $table->unsignedTinyInteger('id')->primary();
                $table->unsignedTinyInteger('owns_column');
            });
        }

        // Preserve the original schema observation if a non-transactional DDL
        // engine stopped the migration after adding the column.
        DB::table(self::REPAIR_STATE)->insertOrIgnore(['id' => 1, 'owns_column' => (int) ! $hasColumn]);

        if (! $hasColumn) {
            Schema::table('price_list_items', function (Blueprint $table): void {
                $table->unsignedInteger('min_quantity')->nullable()->default(1);
            });
        }

        // Legacy NULL and 1 have the same effective pricing threshold.
        DB::table('price_list_items')->whereNull('min_quantity')->update(['min_quantity' => 1]);
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::REPAIR_STATE)) {
            return;
        }

        if (DB::table(self::REPAIR_STATE)->where('id', 1)->value('owns_column')
            && Schema::hasColumn('price_list_items', 'min_quantity')) {
            Schema::table('price_list_items', function (Blueprint $table): void {
                $table->dropColumn('min_quantity');
            });
        }

        Schema::dropIfExists(self::REPAIR_STATE);
    }
};
