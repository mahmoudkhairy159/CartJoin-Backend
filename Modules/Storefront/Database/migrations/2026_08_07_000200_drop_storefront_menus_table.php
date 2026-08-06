<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drops the unused, duplicate storefront_menus and storefront_menu_items
 * tables.
 *
 * CMS (043) is the canonical implementation for tenant navigation menus —
 * it ships real NavigationMenu/NavigationMenuItem models, services, and
 * public routes. The Storefront-owned menu tables were unbuilt scaffold
 * duplicating that exact concept and are removed here (spec 073-storefront,
 * Clarification Q1).
 *
 * The down() re-creates both tables verbatim so a rollback restores the
 * prior scaffold state exactly.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('storefront_menu_items');
        Schema::dropIfExists('storefront_menus');
    }

    public function down(): void
    {
        Schema::create('storefront_menus', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->string('handle');
            $table->string('name');

            $table->timestamps();

            $table->unique(['tenant_id', 'handle']);
            $table->index('tenant_id');
        });

        Schema::create('storefront_menu_items', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('storefront_menu_id');
            $table->foreign('storefront_menu_id')->references('id')->on('storefront_menus')->onDelete('cascade');

            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('label');
            $table->string('url')->nullable();
            $table->enum('target', ['_self', '_blank'])->default('_self');
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedTinyInteger('is_active')->default(1);

            $table->timestamps();

            $table->index('storefront_menu_id');
            $table->index('parent_id');
        });
    }
};
