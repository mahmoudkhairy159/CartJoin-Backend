<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attribute_values', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attribute_id');
            // `label` and `value` are translatable — stored in attribute_value_translations.
            $table->string('color_hex', 7)->nullable();
            $table->integer('sort_order')->default(1);

            $table->foreign('attribute_id')->references('id')->on('attributes')->onDelete('cascade');

            $table->index('attribute_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attribute_values');
    }
};
