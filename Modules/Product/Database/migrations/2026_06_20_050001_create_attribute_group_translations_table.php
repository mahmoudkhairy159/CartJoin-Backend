<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attribute_group_translations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attribute_group_id');
            $table->string('locale', 10);
            $table->string('name');

            $table->foreign('attribute_group_id')->references('id')->on('attribute_groups')->onDelete('cascade');

            $table->unique(['attribute_group_id', 'locale']);
            $table->index('attribute_group_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attribute_group_translations');
    }
};
