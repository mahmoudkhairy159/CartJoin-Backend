<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_page_media', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('cms_page_id');
            $table->foreign('cms_page_id')->references('id')->on('cms_pages')->onDelete('cascade');

            $table->string('disk')->default('s3');
            $table->string('path');
            $table->string('file_name')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->string('alt_text')->nullable();
            $table->integer('sort_order')->default(1);

            $table->timestamps();

            $table->index('cms_page_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_page_media');
    }
};
