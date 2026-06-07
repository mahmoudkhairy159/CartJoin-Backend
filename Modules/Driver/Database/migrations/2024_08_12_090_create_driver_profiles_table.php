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
        Schema::create('driver_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained('drivers')->onDelete('cascade');
            $table->string('preferred_locale', 5)->default('ar');
            $table->tinyInteger('dark_mode')->default(0);
            $table->text('bio')->nullable(); // Personal bio/description
            $table->json('preferences')->nullable(); // UI preferences, notifications, etc.
            $table->json('additional_information')->nullable(); // Additional contact methods
            $table->date('date_of_birth')->nullable();
            $table->foreignId('nationality')->nullable()->constrained('countries')->nullOnDelete();
            $table->string('national_id')->nullable();
            $table->foreignId('home_area')->nullable()->constrained('cities')->nullOnDelete();

            // Address fields
            $table->text('address')->nullable();
            $table->decimal('address_latitude', 10, 7)->nullable();
            $table->decimal('address_longitude', 10, 7)->nullable();

            // Parking address fields
            $table->text('parking_address')->nullable();
            $table->decimal('parking_latitude', 10, 7)->nullable();
            $table->decimal('parking_longitude', 10, 7)->nullable();
            $table->string('alternate_number')->nullable(); // Alternate contact information
            $table->string('emergency_contact')->nullable(); // Emergency contact information
            $table->timestamps();

            $table->unique('driver_id'); // One-to-one relationship
            $table->index('driver_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('driver_o_t_ps');
    }
};
