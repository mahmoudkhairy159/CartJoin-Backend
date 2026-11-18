<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('working_hours', function (Blueprint $table) {
            $table->id();
            $table->morphs('workable');
            $table->tinyInteger('day');
            $table->unsignedTinyInteger('is_open')->default(0);
            $table->timestamps();

            // Unique constraint across workable_type, workable_id and day
            $table->unique(['workable_type', 'workable_id', 'day'], 'unique_workable_day');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('working_hours');
    }
};
