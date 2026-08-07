<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the tenant-admin-configurable home-page layout to storefront_settings.
 *
 * `home_config` stores an ordered list of sections (banner placements,
 * featured categories, featured product rails) that the composition layer
 * resolves into a single cached home-page response (spec 073-storefront,
 * REQ-073-002 / research R5). Nullable so existing rows and fresh tenants
 * without a configured layout degrade to a default composition.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table) {
            $table->json('home_config')->nullable()->after('og_default_image');
        });
    }

    public function down(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table) {
            $table->dropColumn('home_config');
        });
    }
};
