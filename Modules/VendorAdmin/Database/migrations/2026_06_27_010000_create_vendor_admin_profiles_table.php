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
        Schema::create('vendor_admin_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('vendor_admins')->cascadeOnDelete();
            $table->string('preferred_locale', 5)->default('ar');
            $table->text('bio')->nullable(); // Personal bio/description
            $table->json('preferences')->nullable(); // UI preferences, notifications, etc.
            $table->json('additional_information')->nullable(); // Additional contact methods
            $table->date('date_of_birth')->nullable();
            // Optional field: no DB default so omitted values stay NULL (API contract).
            $table->tinyInteger('gender')->nullable();
            $table->string('nationality')->nullable();
            $table->string('national_id')->nullable();

            $table->unique('admin_id'); // One-to-one relationship
            $table->index('admin_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vendor_admin_profiles');
    }
};
