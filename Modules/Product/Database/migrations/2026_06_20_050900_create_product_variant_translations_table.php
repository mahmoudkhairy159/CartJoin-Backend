<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_variant_translations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('variant_id');
            $table->string('locale', 10);
            $table->string('name')->nullable();
            $table->longText('description')->nullable();

            $table->foreign('variant_id')->references('id')->on('product_variants')->onDelete('cascade');

            $table->unique(['variant_id', 'locale']);
            $table->index('variant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variant_translations');
    }
};
