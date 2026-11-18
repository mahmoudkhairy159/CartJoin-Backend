<?php

declare(strict_types=1);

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

            // Polymorphic link to the Area module's Country/State/City models.
            // regionable_type stores the short morph alias ("country"/"state"/"city")
            // registered additively in ShippingServiceProvider::boot().
            $table->string('regionable_type');
            $table->unsignedBigInteger('regionable_id');

            $table->index(['shipping_zone_id']);
            $table->index(['regionable_type', 'regionable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_zone_regions');
    }
};
