<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the product_prices table.
 *
 * Re-written in place per Feature 017 Decision #3 (the Pricing module is
 * pre-release scaffold with no production data). Changes from the original
 * scaffold:
 *   - `type` is now an unsigned TINYINT (backed by the ProductPriceType enum
 *     class) instead of a string enum, per the project's standing enum rule.
 *   - nullable `vendor_id` FK added per Decision #4 (null = tenant price,
 *     set = vendor price, dual-scoped on the vendor surface).
 *   - composite unique index on (variant_id, tenant_id, vendor_id, type,
 *     min_quantity) enforces per-tenant tier uniqueness (constitution I).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('variant_id');
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->unsignedTinyInteger('type')->default(1);
            $table->decimal('price', 10, 2);
            $table->integer('min_quantity')->default(1);
            $table->timestamp('start_at')->nullable();
            $table->timestamp('end_at')->nullable();
            $table->timestamps();

            $table->foreign('variant_id')
                ->references('id')
                ->on('product_variants')
                ->onDelete('cascade');

            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->onDelete('cascade');

            $table->foreign('vendor_id')
                ->references('id')
                ->on('vendors')
                ->onDelete('cascade');

            $table->index('variant_id');
            $table->index('tenant_id');
            $table->index('vendor_id');

            // MySQL treats multiple NULL vendor_id values as distinct, so this
            // allows both tenant (null) and per-vendor (non-null) tiers on the
            // same variant within one tenant.
            $table->unique(
                ['variant_id', 'tenant_id', 'vendor_id', 'type', 'min_quantity'],
                'product_prices_tenant_variant_vendor_type_qty_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_prices');
    }
};
