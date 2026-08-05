<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extends commission_rules with product scoping and the resolver hot-path
 * indexes (data-model.md Migration 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commission_rules', function (Blueprint $table): void {
            // Soft reference (no FK) — mirrors order_items.product_id, so a
            // deleted product cannot cascade away a rule's history.
            $table->unsignedBigInteger('product_id')->nullable()->after('vendor_id');

            $table->index(['tenant_id', 'category_id']);
            $table->index(['tenant_id', 'product_id']);
            // The resolver's hot path: filter by tenant + active status, then
            // order by priority desc.
            $table->index(['tenant_id', 'status', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::table('commission_rules', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'status', 'priority']);
            $table->dropIndex(['tenant_id', 'product_id']);
            $table->dropIndex(['tenant_id', 'category_id']);

            $table->dropColumn('product_id');
        });
    }
};
