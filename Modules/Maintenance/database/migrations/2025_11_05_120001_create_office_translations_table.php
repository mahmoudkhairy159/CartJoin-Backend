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
        Schema::create('office_translations', function (Blueprint $table) {
            $table->id();

            $table->foreignId('office_id')
                ->constrained('offices')
                ->onDelete('cascade');

            $table->string('locale', 10)->index(); // e.g., 'en', 'ar'

            // Translatable fields
            $table->string('title', 150);


            // Unique constraint to prevent duplicate translations
            $table->unique(['office_id', 'locale']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('office_translations');
    }
};

