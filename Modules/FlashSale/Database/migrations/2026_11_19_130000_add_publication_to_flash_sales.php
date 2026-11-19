<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('flash_sales', function (Blueprint $table): void {
            $table->timestamp('published_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->unsignedTinyInteger('allows_stacking')->default(0);
            $table->unsignedTinyInteger('accepts_vendor_proposals')->default(0);
            $table->index(['tenant_id', 'status', 'starts_at'], 'flash_sales_tenant_start_idx');
            $table->index(['status', 'starts_at'], 'flash_sales_status_start_idx');
            $table->index(['status', 'ends_at'], 'flash_sales_status_end_idx');
        });

        DB::table('flash_sales')->update(['allows_stacking' => 1]);
        DB::table('flash_sales')->whereIn('status', [1, 2])
            ->whereColumn('ends_at', '>', 'starts_at')
            ->update(['published_at' => DB::raw('COALESCE(created_at, starts_at)')]);

        Schema::table('flash_sale_products', function (Blueprint $table): void {
            $table->unsignedInteger('per_buyer_limit')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->index(['tenant_id', 'variant_id', 'is_active'], 'flash_sale_products_tenant_variant_idx');
        });
    }

    public function down(): void
    {
        Schema::table('flash_sale_products', function (Blueprint $table): void {
            $table->dropIndex('flash_sale_products_tenant_variant_idx');
            $table->dropColumn(['per_buyer_limit', 'archived_at']);
        });
        Schema::table('flash_sales', function (Blueprint $table): void {
            $table->dropIndex('flash_sales_tenant_start_idx');
            $table->dropIndex('flash_sales_status_start_idx');
            $table->dropIndex('flash_sales_status_end_idx');
            $table->dropColumn(['published_at', 'archived_at', 'allows_stacking', 'accepts_vendor_proposals']);
        });
    }
};
