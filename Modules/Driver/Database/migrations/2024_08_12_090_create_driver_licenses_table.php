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
        Schema::create('driver_licenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->constrained('drivers')->onDelete('cascade');
            $table->string('image')->nullable();
            $table->string('license_number')->unique();
            $table->date('issue_date');
            $table->date('expiry_date');
            $table->json('plate_type')->nullable(); // Bus, truck, etc.
            $table->string('issuing_authority')->nullable();
            $table->tinyInteger('license_class')->nullable(); // A, B, C, etc.
            $table->json('restrictions')->nullable(); // Any driving restrictions
            $table->boolean('is_valid')->default(true);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            // Database indexing for optimization
            $table->index('license_number');

            $table->unique('driver_id'); // One-to-one relationship
            $table->index('driver_id');
            $table->index(['license_number', 'is_valid']);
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
