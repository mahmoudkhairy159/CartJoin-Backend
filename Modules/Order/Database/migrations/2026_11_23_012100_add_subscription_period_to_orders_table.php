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
            $table->timestamp('subscription_order_period_start')->nullable();
            $table->index(['tenant_id', 'subscription_order_period_start'], 'orders_subscription_period_idx');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_subscription_period_idx');
            $table->dropColumn('subscription_order_period_start');
        });
    }
};
