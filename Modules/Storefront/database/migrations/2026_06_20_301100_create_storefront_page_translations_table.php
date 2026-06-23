<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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

    public function down(): void
    {
        Schema::dropIfExists('storefront_page_translations');
    }
};
