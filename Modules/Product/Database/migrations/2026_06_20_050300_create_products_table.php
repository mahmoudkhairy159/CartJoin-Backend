<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();

            // Enum-backed tinyIntegers (see Modules\Product\App\Enums\*).
            $table->unsignedTinyInteger('type')->default(1);     // ProductType::SIMPLE
            $table->unsignedTinyInteger('status')->default(1);   // ProductStatus::DRAFT
            $table->unsignedTinyInteger('weight_unit')->default(2); // WeightUnit::KG

            $table->string('sku')->nullable();
            $table->string('slug')->nullable();
            $table->string('image')->nullable();
            $table->json('image_variants')->nullable();
            $table->integer('sort_order')->default(1);
            $table->unsignedTinyInteger('is_featured')->default(0);
            // Product-level returnability flag (REQ-053-011). Defaults to true
            // so every existing product stays returnable.
            $table->unsignedTinyInteger('is_returnable')->default(1);
            $table->decimal('weight', 10, 3)->nullable();
            $table->decimal('width', 10, 3)->nullable();
            $table->decimal('height', 10, 3)->nullable();
            $table->decimal('depth', 10, 3)->nullable();
            $table->string('dimension_unit', 10)->nullable();
            // Dormant (054-tax-audit): schema-ready for a future tax-class
            // feature. No TaxClass entity exists today and no code path reads
            // this column for rate resolution — Pricing's TaxStage resolves
            // the general rate through Modules\Tax\App\Contracts\
            // TaxResolverInterface instead. Kept nullable and unused until a
            // real tax-class feature is built (spec 054 Clarifications).
            $table->unsignedBigInteger('tax_class_id')->nullable();
            $table->string('meta_title')->nullable();
            $table->text('meta_description')->nullable();
            $table->timestamp('published_at')->nullable();

            $table->nullableMorphs('created_by');
            $table->nullableMorphs('updated_by');

            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            // Per-tenant uniqueness for business identifiers (Constitution Principle I).
            $table->unique(['tenant_id', 'sku']);
            $table->unique(['tenant_id', 'slug']);

            $table->index('tenant_id');
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'is_featured']);
            $table->index(['tenant_id', 'vendor_id']);

            // Newest-first catalog tables for platform, tenant, and vendor staff.
            $table->index('created_at');
            $table->index(['tenant_id', 'created_at'], 'products_tenant_created_idx');
            $table->index(['tenant_id', 'vendor_id', 'created_at'], 'products_tenant_vendor_created_idx');
            $table->index(['tenant_id', 'brand_id', 'created_at'], 'products_tenant_brand_created_idx');

            // Storefront newest and popular sorts both filter on active status.
            $table->index(['tenant_id', 'status', 'created_at'], 'products_tenant_status_created_idx');
            $table->index(['tenant_id', 'status', 'updated_at', 'created_at'], 'products_tenant_status_updated_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
