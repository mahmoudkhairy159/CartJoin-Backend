<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_zones', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedTinyInteger('is_active')->default(1);
            $table->integer('sort_order')->default(1);

            $table->timestamps();

            $table->index(['tenant_id', 'is_active']);
        });

        // Translatable names per locale (astrotomic/laravel-translatable).
        Schema::create('shipping_zone_translations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shipping_zone_id');
            $table->string('locale', 10);
            $table->string('name');

            $table->foreign('shipping_zone_id')->references('id')->on('shipping_zones')->onDelete('cascade');
            $table->unique(['shipping_zone_id', 'locale']);
            $table->index('shipping_zone_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_zone_translations');
        Schema::dropIfExists('shipping_zones');
    }
};
