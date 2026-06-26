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
        Schema::create('tenant_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('set null');
            $table->string('timezone', 50)->default('UTC');
            $table->enum('tax_mode', ['inclusive', 'exclusive', 'none'])->default('none');
            $table->decimal('tax_percentage', 5, 2)->default(0);
            $table->string('payment_gateway')->nullable();
            $table->unsignedBigInteger('shipping_origin_country_id')->nullable();
            $table->unsignedBigInteger('shipping_origin_city_id')->nullable();
            $table->string('logo')->nullable();
            $table->string('favicon')->nullable();
            $table->unsignedTinyInteger('allow_guest_checkout')->default(1);
            $table->enum('marketplace_mode', ['single_vendor', 'multi_vendor'])->default('multi_vendor');
            $table->unsignedTinyInteger('vendor_marketplace_enabled')->default(1);
            $table->integer('low_stock_threshold')->default(5);
            $table->integer('return_window_days')->default(14);
            $table->unsignedTinyInteger('vendor_product_auto_publish')->default(0);
            $table->timestamps();

            $table->foreign('shipping_origin_country_id')->references('id')->on('countries');
            $table->foreign('shipping_origin_city_id')->references('id')->on('cities');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tenant_settings');
    }
};
