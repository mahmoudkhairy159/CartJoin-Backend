<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_rules', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('vendor_id')->nullable();

            // Soft reference (no FK) — mirrors order_items.product_id, so a
            // deleted product cannot cascade away a rule's history.
            $table->unsignedBigInteger('product_id')->nullable();

            $table->unsignedBigInteger('category_id')->nullable();

            $table->enum('type', ['percentage', 'fixed'])->default('percentage');
            $table->decimal('value', 10, 2);
            $table->integer('priority')->default(0);

            $table->enum('status', ['active', 'inactive'])->default('active');

            $table->timestamps();

            $table->index(['tenant_id', 'vendor_id']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'category_id']);
            $table->index(['tenant_id', 'product_id']);
            // The resolver's hot path: filter by tenant + active status, then
            // order by priority desc.
            $table->index(['tenant_id', 'priority', 'created_at'], 'commission_rules_tenant_priority_created_idx');
            $table->index(['tenant_id', 'status', 'priority', 'created_at'], 'commission_rules_status_priority_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_rules');
    }
};
