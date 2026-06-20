<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_zone_regions', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tax_zone_id');
            $table->foreign('tax_zone_id')->references('id')->on('tax_zones')->onDelete('cascade');

            $table->enum('region_type', ['country', 'state', 'city'])->default('country');
            // Polymorphic-style soft reference to countries/states/cities
            $table->unsignedBigInteger('region_id');

            $table->timestamps();

            $table->index(['tax_zone_id', 'region_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_zone_regions');
    }
};
