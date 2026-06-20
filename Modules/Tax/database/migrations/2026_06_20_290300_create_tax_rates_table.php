<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_rates', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('tax_zone_id');
            $table->foreign('tax_zone_id')->references('id')->on('tax_zones')->onDelete('cascade');

            // tax_class_id is a soft cross-module reference (products.tax_class_id) — no FK constraint
            $table->unsignedBigInteger('tax_class_id');

            $table->string('name');
            $table->decimal('rate', 5, 4)->default(0);
            $table->unsignedTinyInteger('is_compound')->default(0);
            $table->unsignedInteger('priority')->default(1);

            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['tenant_id', 'tax_zone_id', 'tax_class_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_rates');
    }
};
