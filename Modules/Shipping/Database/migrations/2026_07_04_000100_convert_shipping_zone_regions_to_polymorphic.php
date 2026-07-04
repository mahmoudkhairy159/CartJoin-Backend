<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Converts shipping_zone_regions from the hand-rolled (region_type enum,
 * region_id bigint) shape to Laravel's idiomatic polymorphic
 * (regionable_type, regionable_id) shape, wiring the table to the Area
 * module's Country/State/City models.
 *
 * The morph aliases ("country", "state", "city") are intentionally equal to
 * the legacy enum values, so the back-fill is a direct copy. Each step is
 * guarded by a Schema::hasColumn check so the migration is idempotent and
 * safe on re-runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('shipping_zone_regions')) {
            return;
        }

        // 1. Add the new polymorphic columns (nullable first so back-fill can run).
        if (! Schema::hasColumn('shipping_zone_regions', 'regionable_type')) {
            Schema::table('shipping_zone_regions', function (Blueprint $table) {
                $table->string('regionable_type')->nullable()->after('shipping_zone_id');
            });
        }

        if (! Schema::hasColumn('shipping_zone_regions', 'regionable_id')) {
            Schema::table('shipping_zone_regions', function (Blueprint $table) {
                $table->unsignedBigInteger('regionable_id')->nullable()->after('regionable_type');
            });
        }

        // 2. Back-fill from legacy columns when they still exist.
        if (Schema::hasColumn('shipping_zone_regions', 'region_type')
            && Schema::hasColumn('shipping_zone_regions', 'region_id')) {
            // Morph aliases map 1:1 to the legacy enum values.
            DB::table('shipping_zone_regions')
                ->whereNull('regionable_type')
                ->update([
                    'regionable_type' => DB::raw('region_type'),
                    'regionable_id' => DB::raw('region_id'),
                ]);
        }

        // 3. Make the new columns NOT NULL once back-filled.
        Schema::table('shipping_zone_regions', function (Blueprint $table) {
            $table->string('regionable_type')->nullable(false)->change();
            $table->unsignedBigInteger('regionable_id')->nullable(false)->change();
        });

        // 4. Composite index for morph lookups.
        Schema::table('shipping_zone_regions', function (Blueprint $table) {
            $table->index(['regionable_type', 'regionable_id']);
        });

        // 5. Drop the legacy columns.
        Schema::table('shipping_zone_regions', function (Blueprint $table) {
            if (Schema::hasColumn('shipping_zone_regions', 'region_type')) {
                $table->dropColumn('region_type');
            }
            if (Schema::hasColumn('shipping_zone_regions', 'region_id')) {
                $table->dropColumn('region_id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('shipping_zone_regions')) {
            return;
        }

        // Restore the legacy columns.
        if (! Schema::hasColumn('shipping_zone_regions', 'region_type')) {
            Schema::table('shipping_zone_regions', function (Blueprint $table) {
                $table->enum('region_type', ['country', 'state', 'city'])
                    ->default('country')
                    ->after('shipping_zone_id');
            });
        }

        if (! Schema::hasColumn('shipping_zone_regions', 'region_id')) {
            Schema::table('shipping_zone_regions', function (Blueprint $table) {
                $table->unsignedBigInteger('region_id')->default(0)->after('region_type');
            });
        }

        // Reverse back-fill.
        DB::table('shipping_zone_regions')
            ->whereNotNull('regionable_type')
            ->update([
                'region_type' => DB::raw('regionable_type'),
                'region_id' => DB::raw('regionable_id'),
            ]);

        Schema::table('shipping_zone_regions', function (Blueprint $table) {
            $table->dropIndex(['regionable_type', 'regionable_id']);
            $table->dropColumn(['regionable_type', 'regionable_id']);
        });
    }
};
