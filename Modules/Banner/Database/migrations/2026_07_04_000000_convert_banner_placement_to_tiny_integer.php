<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Converts the banners.placement column from its original string enum to an
 * unsignedTinyInteger backed by the Modules\Banner\App\Enums\BannerPlacement
 * enum, and backfills any existing rows using the legacy string values.
 *
 * Legacy value map (original migration):
 *   'homepage_hero' => 1 (BannerPlacement::HOMEPAGE_HERO)
 *   'category_top'  => 3 (BannerPlacement::CATEGORY_TOP)
 *   'sidebar'       => 6 (BannerPlacement::SIDEBAR_STICKY)
 *   'popup'         => 5 (BannerPlacement::POPUP)
 */
return new class extends Migration
{
    public function up(): void
    {
        // On fresh installs the create migration already defines `placement` as
        // an unsignedTinyInteger, so there is nothing to convert or backfill.
        // Comparing an integer column against the legacy string values would
        // otherwise raise "1292 Truncated incorrect DOUBLE value" under strict mode.
        if ($this->placementIsNumeric()) {
            return;
        }

        // Backfill existing rows from their legacy string values to the int enum.
        // Done before changing column type so the cast is valid for all rows.
        DB::table('banners')->where('placement', 'homepage_hero')->update(['placement' => 1]);
        DB::table('banners')->where('placement', 'category_top')->update(['placement' => 3]);
        DB::table('banners')->where('placement', 'sidebar')->update(['placement' => 6]);
        DB::table('banners')->where('placement', 'popup')->update(['placement' => 5]);

        Schema::table('banners', function (Blueprint $table) {
            $table->unsignedTinyInteger('placement')->default(1)->change();
        });
    }

    private function placementIsNumeric(): bool
    {
        foreach (Schema::getColumns('banners') as $column) {
            if ($column['name'] === 'placement') {
                return str_contains(strtolower((string) $column['type_name']), 'int');
            }
        }

        return false;
    }

    public function down(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            $table->enum('placement', ['homepage_hero', 'category_top', 'sidebar', 'popup'])
                ->default('homepage_hero')
                ->change();
        });

        DB::table('banners')->where('placement', 1)->update(['placement' => 'homepage_hero']);
        DB::table('banners')->where('placement', 3)->update(['placement' => 'category_top']);
        DB::table('banners')->where('placement', 6)->update(['placement' => 'sidebar']);
        DB::table('banners')->where('placement', 5)->update(['placement' => 'popup']);
    }
};
