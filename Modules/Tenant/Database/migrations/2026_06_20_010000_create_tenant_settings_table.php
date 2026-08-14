<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Tenant\App\Enums\MarketplaceMode;
use Modules\Tenant\App\Enums\TaxMode;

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
            // Closed set persisted as tinyInteger per project convention; the
            // model's TaxModeCast keeps external consumers reading the same
            // legacy string values as before (DATA-001).
            $table->tinyInteger('tax_mode')->default(TaxMode::NONE->value);
            $table->decimal('tax_percentage', 5, 2)->default(0);
            $table->string('payment_gateway')->nullable();
            $table->unsignedBigInteger('shipping_origin_country_id')->nullable();
            $table->unsignedBigInteger('shipping_origin_city_id')->nullable();
            $table->string('logo')->nullable();
            $table->string('favicon')->nullable();
            $table->unsignedTinyInteger('allow_guest_checkout')->default(1);
            // Closed set persisted as tinyInteger per project convention; the
            // model's MarketplaceModeCast keeps external consumers reading the
            // same legacy string values as before (DATA-001).
            $table->tinyInteger('marketplace_mode')->default(MarketplaceMode::MULTI_VENDOR->value);
            $table->unsignedTinyInteger('vendor_marketplace_enabled')->default(1);
            $table->integer('low_stock_threshold')->default(5);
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
