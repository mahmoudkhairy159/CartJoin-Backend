<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refund_items', function (Blueprint $table) {
            $table->decimal('tax_amount', 12, 2)->default(0)->after('amount');
            $table->index('order_item_id');
            $table->unique(['refund_id', 'order_item_id'], 'refund_items_refund_id_order_item_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('refund_items', function (Blueprint $table) {
            $table->dropUnique('refund_items_refund_id_order_item_id_unique');
            $table->dropIndex(['order_item_id']);
            $table->dropColumn('tax_amount');
        });
    }
};
