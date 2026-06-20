<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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

    public function down(): void
    {
        Schema::dropIfExists('storefront_menu_items');
    }
};
