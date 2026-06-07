<?php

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
        Schema::create('car_wash_translations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('car_wash_id')
                ->constrained('car_washes')
                ->onDelete('cascade');

            $table->string('locale', 10)->index(); // e.g., 'en', 'ar'

            // Translatable fields
            $table->string('title', 150);


            // Unique constraint to prevent duplicate translations
            $table->unique(['car_wash_id', 'locale']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('car_wash_translations');
    }
};

