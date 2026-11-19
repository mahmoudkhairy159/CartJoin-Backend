<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pricing_companies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->unique(['tenant_id', 'name']);
        });
        Schema::create('pricing_company_locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('pricing_companies')->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });
        Schema::create('pricing_company_memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('pricing_company_locations')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id']);
        });
        Schema::create('pricing_storefront_channels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('host', 253);
            $table->timestamps();
            $table->unique(['tenant_id', 'host']);
        });
        Schema::create('pricing_product_access', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('location_id')->nullable();
            $table->unsignedBigInteger('channel_id')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'product_id']);
        });
        Schema::table('price_list_versions', function (Blueprint $table): void {
            // Retain assignment identity with each immutable published version.
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('location_id')->nullable();
            $table->unsignedBigInteger('channel_id')->nullable();
            $table->unsignedTinyInteger('vendor_terms_required')->default(0);
        });
        Schema::create('price_list_vendor_proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('price_list_version_id')->constrained('price_list_versions')->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->unsignedBigInteger('variant_id');
            $table->unsignedTinyInteger('state')->default(1)->comment('1=pending, 2=approved, 3=declined');
            $table->unsignedTinyInteger('funding_owner')->default(1)->comment('1=vendor, 2=tenant');
            $table->unsignedTinyInteger('allow_stacking');
            $table->decimal('unit_floor', 10, 2);
            $table->decimal('tenant_funding_per_unit', 10, 2)->default(0);
            $table->char('terms_hash', 64);
            $table->json('terms');
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->dateTime('decided_at', 6)->nullable();
            $table->timestamps();
            $table->unique(['price_list_version_id', 'variant_id', 'terms_hash'], 'pl_vendor_proposal_terms_unique');
            $table->index(['tenant_id', 'vendor_id', 'state']);
        });
        Schema::table('price_list_version_items', function (Blueprint $table): void {
            $table->json('vendor_agreement')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('price_list_version_items', fn (Blueprint $table) => $table->dropColumn('vendor_agreement'));
        Schema::dropIfExists('price_list_vendor_proposals');
        Schema::table('price_list_versions', fn (Blueprint $table) => $table->dropColumn(['company_id', 'location_id', 'channel_id', 'vendor_terms_required']));
        Schema::dropIfExists('pricing_product_access');
        Schema::dropIfExists('pricing_storefront_channels');
        Schema::dropIfExists('pricing_company_memberships');
        Schema::dropIfExists('pricing_company_locations');
        Schema::dropIfExists('pricing_companies');
    }
};
