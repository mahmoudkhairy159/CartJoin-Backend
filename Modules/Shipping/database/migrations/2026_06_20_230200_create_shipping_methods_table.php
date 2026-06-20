<?php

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

            $table->string('name');

            $table->enum('type', ['flat_rate', 'weight_based', 'free', 'pickup'])->default('flat_rate');

            $table->unsignedTinyInteger('is_active')->default(1);
            $table->integer('sort_order')->default(0);
            $table->integer('estimated_days')->nullable();
            $table->string('carrier')->nullable();

            $table->timestamps();

            $table->index(['tenant_id', 'shipping_zone_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_methods');
    }
};
