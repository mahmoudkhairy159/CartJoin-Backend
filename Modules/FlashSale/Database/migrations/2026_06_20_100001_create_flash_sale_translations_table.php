<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flash_sale_translations', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('flash_sale_id');
            $table->foreign('flash_sale_id')->references('id')->on('flash_sales')->onDelete('cascade');

            $table->string('locale', 10)->index();
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();

            $table->unique(['flash_sale_id', 'locale', 'slug']);
            $table->index('slug');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flash_sale_translations');
    }
};
