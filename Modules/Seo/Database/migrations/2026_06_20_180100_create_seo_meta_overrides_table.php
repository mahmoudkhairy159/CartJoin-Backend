<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * REVISED 2026-08-07 — Constitution Principle III compliance.
 *
 * The original scaffold declared `entity_type` as a database-native
 * `enum('product','category','page','brand')` column, which the constitution
 * explicitly forbids ("Do not use database-native `enum` columns"). This
 * migration is rewritten IN PLACE (the module is scaffolded and has never
 * shipped, so there is no data-migration concern) to persist the closed set
 * as an `unsignedTinyInteger` whose values are governed by the
 * `Modules\Seo\App\Enums\SeoEntityType` int-backed enum
 * (PRODUCT=1, CATEGORY=2, PAGE=3, BRAND=4). No other column changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_meta_overrides', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            // Closed set persisted as tinyInteger (Principle III). Values
            // 1..4 are governed by SeoEntityType; 0 is never a value.
            $table->unsignedTinyInteger('entity_type');
            $table->unsignedBigInteger('entity_id');

            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->text('keywords')->nullable();
            $table->string('og_image')->nullable();
            $table->string('canonical_url')->nullable();

            $table->unsignedTinyInteger('noindex')->default(0);

            $table->timestamps();

            $table->unique(['tenant_id', 'entity_type', 'entity_id']);
            $table->index(['tenant_id', 'entity_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_meta_overrides');
    }
};
