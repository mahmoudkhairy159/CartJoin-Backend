<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_methods', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('shipping_zone_id');
            $table->foreign('shipping_zone_id')->references('id')->on('shipping_zones')->onDelete('cascade');

            // tinyInt backed by the ShippingMethodType enum (PHP native enum).
            // 1=flat_rate, 2=weight_based, 3=free, 4=pickup (see App/Enums/ShippingMethodType).
            $table->unsignedTinyInteger('type')->default(1);

            $table->unsignedTinyInteger('is_active')->default(1);
            $table->integer('sort_order')->default(1);
            $table->integer('estimated_days')->nullable();
            $table->string('carrier')->nullable();

            $table->timestamps();

            $table->index(['tenant_id', 'shipping_zone_id', 'is_active']);
        });

        // Translatable names per locale (astrotomic/laravel-translatable).
        Schema::create('shipping_method_translations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shipping_method_id');
            $table->string('locale', 10);
            $table->string('name');
            $table->text('description')->nullable();

            $table->foreign('shipping_method_id')->references('id')->on('shipping_methods')->onDelete('cascade');
            $table->unique(['shipping_method_id', 'locale']);
            $table->index('shipping_method_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_method_translations');
        Schema::dropIfExists('shipping_methods');
    }
};
