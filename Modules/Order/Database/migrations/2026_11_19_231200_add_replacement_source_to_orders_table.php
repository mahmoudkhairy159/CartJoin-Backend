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
            $table->unsignedBigInteger('replacement_for_return_id')->nullable();
            $table->unique(['tenant_id', 'replacement_for_return_id'], 'order_replacement_source_unique');
            // The platform purchase list scopes across stores to a single signed-in buyer.
            $table->index(['user_id', 'is_guest_checkout', 'replacement_for_return_id', 'id'], 'orders_customer_purchases_idx');
            $table->dropIndex('orders_user_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            // Keep an index supporting the user foreign key during rollback.
            $table->index('user_id', 'orders_user_id_idx');
            $table->dropIndex('orders_customer_purchases_idx');
            $table->dropUnique('order_replacement_source_unique');
            $table->dropColumn('replacement_for_return_id');
        });
    }
};
