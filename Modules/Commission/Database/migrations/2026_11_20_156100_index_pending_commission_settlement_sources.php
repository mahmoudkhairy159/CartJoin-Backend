<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_item_commissions', fn (Blueprint $table) => $table->index(
            ['tenant_id', 'vendor_id', 'currency_id', 'settled_at', 'available_at', 'created_at'], 'commission_pending_settlement_window',
        ));
    }

    public function down(): void
    {
        Schema::table('order_item_commissions', fn (Blueprint $table) => $table->dropIndex('commission_pending_settlement_window'));
    }
};
