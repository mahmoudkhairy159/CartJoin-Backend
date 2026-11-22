<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('tenant_branch_id')->nullable()->constrained('tenant_branches')->restrictOnDelete();
            $table->unsignedBigInteger('fulfillment_location_id')->nullable();
            $table->index(['tenant_id', 'tenant_branch_id', 'status'], 'orders_tenant_branch_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_tenant_branch_status_idx');
            $table->dropConstrainedForeignId('tenant_branch_id');
            $table->dropColumn('fulfillment_location_id');
        });
    }
};
