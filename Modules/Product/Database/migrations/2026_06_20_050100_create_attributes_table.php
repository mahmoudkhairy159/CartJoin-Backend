<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attributes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('attribute_group_id')->nullable();
            // `name` is translatable — stored in attribute_translations.

            // Enum-backed tinyInteger (see Modules\Product\App\Enums\AttributeType).
            $table->unsignedTinyInteger('type')->default(1); // AttributeType::SELECT

            $table->unsignedTinyInteger('is_filterable')->default(0);
            $table->unsignedTinyInteger('is_required')->default(0);
            $table->integer('sort_order')->default(1);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->foreign('attribute_group_id')->references('id')->on('attribute_groups')->onDelete('set null');

            $table->index('tenant_id');
            $table->index('attribute_group_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attributes');
    }
};
