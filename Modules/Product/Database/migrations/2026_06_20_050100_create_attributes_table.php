<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attributes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attribute_group_id')->nullable();
            $table->enum('type', ['select', 'text', 'color', 'boolean'])->default('select');
            $table->unsignedTinyInteger('is_filterable')->default(0);
            $table->unsignedTinyInteger('is_required')->default(0);
            $table->integer('sort_order')->default(0);

            $table->foreign('attribute_group_id')->references('id')->on('attribute_groups')->onDelete('set null');

            $table->index('attribute_group_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attributes');
    }
};
