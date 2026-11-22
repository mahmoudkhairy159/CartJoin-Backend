<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL may commit an earlier ALTER even when a later one fails.
        if (! Schema::hasColumn('orders', 'replacement_for_return_id')) {
            Schema::table('orders', fn (Blueprint $table) => $table->unsignedBigInteger('replacement_for_return_id')->nullable());
        }

        if (! Schema::hasIndex('orders', 'order_replacement_source_unique')) {
            Schema::table('orders', fn (Blueprint $table) => $table->unique(['tenant_id', 'replacement_for_return_id'], 'order_replacement_source_unique'));
        }

        if (! Schema::hasIndex('orders', 'orders_customer_purchases_idx')) {
            // The platform purchase list scopes across stores to a single signed-in buyer.
            Schema::table('orders', fn (Blueprint $table) => $table->index(['user_id', 'is_guest_checkout', 'replacement_for_return_id', 'id'], 'orders_customer_purchases_idx'));
        }

        if (Schema::hasIndex('orders', 'orders_user_id_idx')) {
            Schema::table('orders', fn (Blueprint $table) => $table->dropIndex('orders_user_id_idx'));
        }
    }

    public function down(): void
    {
        // Keep an index supporting the user foreign key during rollback.
        if (! Schema::hasIndex('orders', 'orders_user_id_idx')) {
            Schema::table('orders', fn (Blueprint $table) => $table->index('user_id', 'orders_user_id_idx'));
        }

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_customer_purchases_idx');
            $table->dropUnique('order_replacement_source_unique');
            $table->dropColumn('replacement_for_return_id');
        });
    }
};
