<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('navigation_menu_items', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('navigation_menu_id');
            $table->foreign('navigation_menu_id')->references('id')->on('navigation_menus')->onDelete('cascade');

            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('label');
            $table->string('url')->nullable();
            // NavigationMenuItemLinkType: 1 = cms_page, 2 = category.
            // Null means the item is an external URL or a plain label.
            $table->unsignedTinyInteger('entity_type')->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->integer('sort_order')->default(1);
            $table->string('target')->default('_self');
            $table->unsignedTinyInteger('is_active')->default(1);

            $table->timestamps();

            $table->index(['navigation_menu_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('navigation_menu_items');
    }
};
