<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NOTE: The canonical schema for this table (per the live database) uses
 * `status` (tinyInteger default 1) — NOT `is_active`. ActiveScope hard-codes
 * `is_active`, so ShippingProvider deliberately does NOT use HasActiveScope;
 * status filtering is done manually. This migration is aligned with the live
 * DB so a fresh `migrate` produces the same shape that production runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_providers', function (Blueprint $table) {
            $table->id();

            $table->string('code')->unique();
            $table->string('name');

            $table->unsignedTinyInteger('status')->default(1);

            $table->unsignedTinyInteger('supports_labels')->default(0);
            $table->unsignedTinyInteger('supports_tracking')->default(0);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_providers');
    }
};
