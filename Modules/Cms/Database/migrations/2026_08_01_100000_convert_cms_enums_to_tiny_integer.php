<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/**
 * Convert CMS string-backed enum columns to unsignedTinyInteger for
 * optimal storage and index performance, matching the project convention
 * (BannerPlacement, ProductStatus, ContactMessageStatus, etc.).
 *
 * Maps:
 *   cms_pages.status:          'draft' → 1, 'published' → 2, 'archived' → 3
 *   content_blocks.type:       'html' → 1, 'text' → 2, 'markdown' → 3
 *   navigation_menu_items.entity_type: 'cms_page' → 1, 'category' → 2
 */
return new class extends Migration
{
    public function up(): void
    {
        // --- cms_pages.status: ENUM → unsignedTinyInteger DEFAULT 1 ---
        DB::table('cms_pages')->where('status', 'draft')->update(['status' => 1]);
        DB::table('cms_pages')->where('status', 'published')->update(['status' => 2]);
        DB::table('cms_pages')->where('status', 'archived')->update(['status' => 3]);

        Schema::table('cms_pages', function (Blueprint $table) {
            $table->unsignedTinyInteger('status')->default(1)->change();
        });

        // --- content_blocks.type: string → unsignedTinyInteger DEFAULT 1 ---
        DB::table('content_blocks')->where('type', 'html')->update(['type' => 1]);
        DB::table('content_blocks')->where('type', 'text')->update(['type' => 2]);
        DB::table('content_blocks')->where('type', 'markdown')->update(['type' => 3]);

        Schema::table('content_blocks', function (Blueprint $table) {
            $table->unsignedTinyInteger('type')->default(1)->change();
        });

        // --- navigation_menu_items.entity_type: string → unsignedTinyInteger NULLABLE ---
        DB::table('navigation_menu_items')->where('entity_type', 'cms_page')->update(['entity_type' => 1]);
        DB::table('navigation_menu_items')->where('entity_type', 'category')->update(['entity_type' => 2]);

        Schema::table('navigation_menu_items', function (Blueprint $table) {
            $table->unsignedTinyInteger('entity_type')->nullable()->change();
        });
    }

    public function down(): void
    {
        // --- cms_pages.status: unsignedTinyInteger → ENUM ---
        DB::table('cms_pages')->where('status', 1)->update(['status' => 'draft']);
        DB::table('cms_pages')->where('status', 2)->update(['status' => 'published']);
        DB::table('cms_pages')->where('status', 3)->update(['status' => 'archived']);

        Schema::table('cms_pages', function (Blueprint $table) {
            $table->enum('status', ['draft', 'published', 'archived'])->default('draft')->change();
        });

        // --- content_blocks.type: unsignedTinyInteger → string ---
        DB::table('content_blocks')->where('type', 1)->update(['type' => 'html']);
        DB::table('content_blocks')->where('type', 2)->update(['type' => 'text']);
        DB::table('content_blocks')->where('type', 3)->update(['type' => 'markdown']);

        Schema::table('content_blocks', function (Blueprint $table) {
            $table->string('type')->default('html')->change();
        });

        // --- navigation_menu_items.entity_type: unsignedTinyInteger → string ---
        DB::table('navigation_menu_items')->where('entity_type', 1)->update(['entity_type' => 'cms_page']);
        DB::table('navigation_menu_items')->where('entity_type', 2)->update(['entity_type' => 'category']);

        Schema::table('navigation_menu_items', function (Blueprint $table) {
            $table->string('entity_type')->nullable()->change();
        });
    }
};
