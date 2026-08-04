<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owned by Refund deliberately — see specs/052-refund/data-model.md.
 * Modules/Order migrations are not reopened.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('refunded_total', 12, 2)->default(0)->after('grand_total');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('refunded_amount', 12, 2)->default(0)->after('line_total');
            $table->integer('refunded_qty')->default(0)->after('refunded_amount');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['refunded_amount', 'refunded_qty']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('refunded_total');
        });
    }
};
