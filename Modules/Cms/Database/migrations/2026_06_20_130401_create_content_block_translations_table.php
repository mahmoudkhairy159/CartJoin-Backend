<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_block_translations', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('content_block_id');
            $table->foreign('content_block_id')->references('id')->on('content_blocks')->onDelete('cascade');

            $table->string('locale', 10)->index();
            $table->longText('content')->nullable();

            $table->unique(['content_block_id', 'locale']);

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_block_translations');
    }
};
