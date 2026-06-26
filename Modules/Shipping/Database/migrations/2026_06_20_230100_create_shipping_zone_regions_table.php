<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_zone_regions', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('shipping_zone_id');
            $table->foreign('shipping_zone_id')->references('id')->on('shipping_zones')->onDelete('cascade');

            $table->enum('region_type', ['country', 'state', 'city'])->default('country');
            $table->unsignedBigInteger('region_id');

            $table->index(['shipping_zone_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_zone_regions');
    }
};
