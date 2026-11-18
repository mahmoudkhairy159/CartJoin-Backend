<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_location_translations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('inventory_location_id');
            $table->string('locale', 10);
            $table->string('name');

            $table->foreign('inventory_location_id')->references('id')->on('inventory_locations')->onDelete('cascade');

            $table->unique(['inventory_location_id', 'locale'], 'inv_loc_trans_unique');
            $table->index('inventory_location_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_location_translations');
    }
};
