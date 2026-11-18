<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('navigation_menu_translations', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('navigation_menu_id');
            $table->foreign('navigation_menu_id')->references('id')->on('navigation_menus')->onDelete('cascade');

            $table->string('locale', 10)->index();
            $table->string('name');
            $table->string('slug');

            $table->unique(['navigation_menu_id', 'locale', 'slug'], 'nav_menu_trans_unique');
            $table->index('slug');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('navigation_menu_translations');
    }
};
