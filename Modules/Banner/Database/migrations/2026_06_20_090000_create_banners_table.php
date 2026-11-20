<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Banner\App\Enums\BannerPlacement;

/**
 * Creates the `banners` table with `placement` stored as an unsignedTinyInteger
 * backed by the Modules\Banner\App\Enums\BannerPlacement enum.
 *
 * History note: an earlier revision of this migration defined `placement` as a
 * string enum ('homepage_hero', 'category_top', 'sidebar', 'popup'). That was
 * later converted to the integer-backed enum in a separate migration, which has
 * now been folded back in here. On a fresh install the column is created
 * directly as unsignedTinyInteger, so the legacy backfill below is a no-op. It
 * only does work when this migration runs against a pre-existing `banners`
 * table whose `placement` column still holds the legacy string values.
 *
 * Legacy value map (string => BannerPlacement case):
 *   'homepage_hero' => 1 (BannerPlacement::HOMEPAGE_HERO)
 *   'category_top'  => 3 (BannerPlacement::CATEGORY_TOP)
 *   'sidebar'       => 6 (BannerPlacement::SIDEBAR_STICKY)
 *   'popup'         => 5 (BannerPlacement::POPUP)
 */
return new class extends Migration
{
    public function up(): void
    {
        // Only create the table when it does not yet exist. If it already
        // exists (e.g. created by the older enum version of this migration),
        // we skip creation and fall through to the legacy backfill below.
        if (! Schema::hasTable('banners')) {
            Schema::create('banners', function (Blueprint $table) {
                $table->id();

                $table->unsignedBigInteger('tenant_id');
                $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

                $table->string('image')->nullable();
                $table->string('mobile_image')->nullable();
                $table->json('image_sources')->nullable();
                $table->string('link_url')->nullable();
                $table->string('link_target')->default('_self');
                // Placement is stored as a tinyInteger referencing BannerPlacement enum.
                $table->unsignedTinyInteger('placement')->default(BannerPlacement::HOMEPAGE_HERO)->comment('Banner placement enum values: 1: HOMEPAGE_HERO, 2: HOMEPAGE_PROMO, 3: CATEGORY_TOP, 4: PRODUCT_PAGE_SIDE, 5: POPUP, 6: SIDEBAR_STICKY');
                $table->integer('sort_order')->default(1);
                $table->unsignedTinyInteger('is_active')->default(1);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();

                $table->nullableMorphs('created_by');
                $table->nullableMorphs('updated_by');
                $table->timestamps();

                $table->index(['tenant_id', 'placement', 'is_active']);
                $table->index(['tenant_id']);
            });
        }

        $this->backfillLegacyPlacementValues();
    }

    /**
     * If the `placement` column still holds the legacy string enum values,
     * backfill them to the matching BannerPlacement integer values and convert
     * the column to unsignedTinyInteger. No-op on fresh installs where the
     * column is already an integer — comparing an integer column against the
     * legacy strings would otherwise raise "1292 Truncated incorrect DOUBLE
     * value" under strict mode.
     */
    private function backfillLegacyPlacementValues(): void
    {
        if ($this->placementIsNumeric()) {
            return;
        }

        // Backfill before changing column type so the cast is valid for all rows.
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
        Schema::dropIfExists('banners');
    }
};
