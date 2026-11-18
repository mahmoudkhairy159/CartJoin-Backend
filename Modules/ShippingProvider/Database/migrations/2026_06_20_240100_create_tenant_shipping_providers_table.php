<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_shipping_providers', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('provider_id');
            $table->foreign('provider_id')->references('id')->on('shipping_providers')->onDelete('cascade');

            $table->text('credentials')->nullable();
            $table->unsignedTinyInteger('is_active')->default(1);

            /**
             * REQ-048-001: per-tenant, per-provider opt-in gate for the Vendor
             * label-purchase surface. Defaults to 0 (disabled) — no tenant silently
             * grants vendors label-spending capability on deploy; a Tenant Admin must
             * explicitly opt in per provider (Clarifications, 2026-07-10).
             */
            $table->unsignedTinyInteger('vendor_label_purchase_enabled')->default(0);

            $table->timestamps();

            $table->unique(['tenant_id', 'provider_id']);
            $table->index(['tenant_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_shipping_providers');
    }
};
