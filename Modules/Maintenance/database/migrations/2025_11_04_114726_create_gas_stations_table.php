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
        Schema::create('gas_stations', function (Blueprint $table) {
            $table->id();

            // Non-translatable fields
            $table->boolean('is_petrol')->default(false)->index();
            $table->boolean('is_gas')->default(false)->index();
            $table->unsignedBigInteger('fuel_brand_id')->nullable()->index();
            $table->foreign('fuel_brand_id')
                ->references('id')
                ->on('fuel_brands')
                ->onDelete('set null');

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
        Schema::dropIfExists('gas_stations');
    }
};
