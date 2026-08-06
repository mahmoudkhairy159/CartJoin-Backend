<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the 6 SEO config columns the SEO module doc
 * (`documentation/modules/seo.md` → "Tenant SEO Settings") prescribes but
 * that `tenant_settings` does not yet carry. None of these existed anywhere
 * before this migration (verified 2026-08-07).
 *
 * Follows Review's (071) `add_review_auto_approve_to_tenant_settings_table`
 * precedent: a module extends the Tenant module's settings table for its own
 * doc-referenced config, rather than inventing a parallel table. All 6 are
 * additive; `down()` reverses them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_settings', function (Blueprint $table) {
            $table->string('seo_google_analytics_id', 50)->nullable()->after('review_auto_approve');
            $table->string('seo_google_tag_manager_id', 50)->nullable()->after('seo_google_analytics_id');
            $table->string('seo_facebook_pixel_id', 50)->nullable()->after('seo_google_tag_manager_id');
            $table->text('seo_robots_custom')->nullable()->after('seo_facebook_pixel_id');
            // Boolean persisted as tinyInteger (0/1) per Constitution.
            $table->unsignedTinyInteger('seo_noindex_out_of_stock')->default(0)->after('seo_robots_custom');
            $table->string('seo_sitemap_change_frequency', 20)->default('weekly')->after('seo_noindex_out_of_stock');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_settings', function (Blueprint $table) {
            $table->dropColumn([
                'seo_google_analytics_id',
                'seo_google_tag_manager_id',
                'seo_facebook_pixel_id',
                'seo_robots_custom',
                'seo_noindex_out_of_stock',
                'seo_sitemap_change_frequency',
            ]);
        });
    }
};
