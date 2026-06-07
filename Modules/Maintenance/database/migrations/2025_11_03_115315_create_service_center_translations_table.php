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
        Schema::create('service_center_translations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('service_center_id')
                ->constrained('service_centers')
                ->onDelete('cascade');

            $table->string('locale', 10)->index(); // e.g., 'en', 'ar'

            // Translatable fields
            $table->string('title', 150);


            // Unique constraint to prevent duplicate translations
            $table->unique(['service_center_id', 'locale']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_center_translations');
    }
};
