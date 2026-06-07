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
        Schema::create('fuel_brand_translations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('fuel_brand_id')
                ->constrained('fuel_brands')
                ->onDelete('cascade');

            $table->string('locale', 10)->index(); // e.g., 'en', 'ar'

            // Translatable fields
            $table->string('title', 150);
            $table->text('description')->nullable();


            // Unique constraint to prevent duplicate translations
            $table->unique(['fuel_brand_id', 'locale']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fuel_brand_translations');
    }
};

