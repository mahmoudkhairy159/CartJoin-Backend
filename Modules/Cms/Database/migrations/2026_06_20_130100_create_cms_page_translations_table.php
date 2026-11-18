<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_page_translations', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('cms_page_id');
            $table->foreign('cms_page_id')->references('id')->on('cms_pages')->onDelete('cascade');

            $table->string('locale', 10)->index();
            $table->string('title');
            $table->string('slug');
            $table->longText('content')->nullable();
            $table->string('meta_title')->nullable();
            $table->text('meta_description')->nullable();

            $table->unique(['cms_page_id', 'locale', 'slug'], 'cms_page_trans_unique');
            $table->index('slug');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_page_translations');
    }
};
