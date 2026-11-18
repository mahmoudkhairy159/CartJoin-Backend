<?php

declare(strict_types=1);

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
            $table->foreign('currency_id')->references('id')->on('currencies')->restrictOnDelete();

            // DERIVED — never written by an API client. TenantSettingObserver
            // copies it from the shipping-origin country's IANA zone whenever
            // that country changes; falls back to UTC when unset.
            $table->string('timezone', 64)->default('UTC');

            // DERIVED — never written by an API client. TaxObserver mirrors the
            // tenant's active `taxes.rate` here so consumers can read the
            // effective rate without joining Tax. Same precision as taxes.rate.
            $table->decimal('tax_rate', 8, 4)->default(0);

            // Shipping origin is stored as a full country → state → city chain
            // so callers never have to re-derive the parents; the Settings
            // update requests enforce that the chain is internally consistent.
            $table->unsignedBigInteger('shipping_origin_country_id')->nullable();
            $table->unsignedBigInteger('shipping_origin_state_id')->nullable();
            $table->unsignedBigInteger('shipping_origin_city_id')->nullable();

            $table->unsignedTinyInteger('allow_guest_checkout')->default(1);
            $table->unsignedTinyInteger('vendor_marketplace_enabled')->default(1);
            $table->integer('return_window_days')->default(14);
            $table->unsignedTinyInteger('vendor_product_auto_publish')->default(0);
            // REQ-071-002: when true, a freshly submitted review is published
            // immediately (`approved`); when false (default), it waits in
            // `pending` for a Tenant Admin to moderate.
            $table->unsignedTinyInteger('review_auto_approve')->default(0);
            // SEO module config columns (`documentation/modules/seo.md` →
            // "Tenant SEO Settings").
            $table->string('seo_google_analytics_id', 50)->nullable();
            $table->string('seo_google_tag_manager_id', 50)->nullable();
            $table->string('seo_facebook_pixel_id', 50)->nullable();
            $table->text('seo_robots_custom')->nullable();
            $table->unsignedTinyInteger('seo_noindex_out_of_stock')->default(0);
            $table->string('seo_sitemap_change_frequency', 20)->default('weekly');
            $table->timestamps();
            // REQ-032-007 — actor tracking on tenant settings writes.
            $table->nullableMorphs('created_by');
            $table->nullableMorphs('updated_by');

            $table->foreign('shipping_origin_country_id')->references('id')->on('countries');
            $table->foreign('shipping_origin_state_id')->references('id')->on('states');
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
