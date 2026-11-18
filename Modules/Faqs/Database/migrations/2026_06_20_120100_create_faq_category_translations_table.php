<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faq_category_translations', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('faq_category_id');
            $table->foreign('faq_category_id')->references('id')->on('faq_categories')->onDelete('cascade');

            $table->string('locale', 10)->index();
            $table->string('name');
            $table->string('slug');

            $table->unique(['faq_category_id', 'locale', 'slug'], 'faq_cat_trans_unique');
            $table->index('slug');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faq_category_translations');
    }
};
