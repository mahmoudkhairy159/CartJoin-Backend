<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drops the unused, duplicate storefront_pages and
 * storefront_page_translations tables.
 *
 * CMS (043) is the canonical implementation for tenant pages — it ships
 * real CmsPage/CmsPageTranslation models, services, and public routes.
 * The Storefront-owned page tables were unbuilt scaffold duplicating
 * that exact concept and are removed here to eliminate dual-implementation
 * drift (spec 073-storefront, Clarification Q1).
 *
 * The down() re-creates both tables verbatim so a rollback restores the
 * prior scaffold state exactly.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('storefront_page_translations');
        Schema::dropIfExists('storefront_pages');
    }

    public function down(): void
    {
        Schema::create('storefront_pages', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->string('slug');
            $table->enum('template', ['blank', 'about', 'contact', 'terms', 'policy'])->default('blank');

            $table->unsignedTinyInteger('is_published')->default(0);
            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();

            $table->unique(['tenant_id', 'slug']);
            $table->index(['tenant_id', 'is_published']);
        });

        Schema::create('storefront_page_translations', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('storefront_page_id');
            $table->foreign('storefront_page_id')->references('id')->on('storefront_pages')->onDelete('cascade');

            $table->string('locale', 10)->index();

            $table->string('title');
            $table->longText('content')->nullable();
            $table->string('meta_title')->nullable();
            $table->text('meta_description')->nullable();

            $table->unique(['storefront_page_id', 'locale'], 'storefront_page_trans_unique');
        });
    }
};
