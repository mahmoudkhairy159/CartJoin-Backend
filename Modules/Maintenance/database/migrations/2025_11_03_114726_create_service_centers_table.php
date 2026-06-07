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
        Schema::create('service_centers', function (Blueprint $table) {
            $table->id();

            // Non-translatable fields
            $table->boolean('is_periodic')->default(false)->index();
            $table->boolean('is_critical')->default(false)->index();
            $table->boolean('status')->default(true)->index();

            $table->unsignedBigInteger('state_id')->index();
            $table->unsignedBigInteger('city_id')->index();
            $table->foreign('state_id')
                ->references('id')
                ->on('states')
                ->cascadeOnDelete();
            $table->foreign('city_id')
                ->references('id')
                ->on('cities')
                ->cascadeOnDelete();
            $table->string('address', 255);

            // Coordinates
            $table->decimal('latitude', 10, 7)->nullable()->index();
            $table->decimal('longitude', 10, 7)->nullable()->index();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_centers');
    }
};
