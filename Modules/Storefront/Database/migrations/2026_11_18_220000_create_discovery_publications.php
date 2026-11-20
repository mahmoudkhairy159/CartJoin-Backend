<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discovery_stores', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->tinyInteger('opted_in')->default(0);
            $table->tinyInteger('status')->default(1); // 1 pending, 2 approved, 3 rejected
            $table->unsignedInteger('revision')->default(1);
            $table->string('storefront_url', 500)->nullable();
            $table->text('review_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'opted_in', 'id', 'tenant_id'], 'discovery_stores_public_cursor_index');
            $table->index(['status', 'id']);
        });
        Schema::create('discovery_vendor_consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->tinyInteger('opted_in')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'vendor_id']);
        });
        Schema::create('discovery_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->tinyInteger('opted_in')->default(0);
            $table->tinyInteger('status')->default(1);
            $table->unsignedInteger('revision')->default(1);
            $table->text('review_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->json('public_payload')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->string('sync_error', 100)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'product_id']);
            $table->index(['status', 'opted_in', 'id']);
            $table->index(['status', 'id']);
            $table->index(['tenant_id', 'id']);
        });
        Schema::create('discovery_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->nullable(); // Retain review reference after offer deletion.
            $table->tinyInteger('status');
            $table->text('notes');
            $table->foreignId('reviewed_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('created_at');
            $table->index(['tenant_id', 'product_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discovery_reviews');
        Schema::dropIfExists('discovery_offers');
        Schema::dropIfExists('discovery_vendor_consents');
        Schema::dropIfExists('discovery_stores');
    }
};
