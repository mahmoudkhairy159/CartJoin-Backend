<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refunds', fn (Blueprint $table) => $table->index(
            ['tenant_id', 'currency_id', 'status', 'settled_at'], 'refund_succeeded_settlement_window',
        ));
    }

    public function down(): void
    {
        Schema::table('refunds', fn (Blueprint $table) => $table->dropIndex('refund_succeeded_settlement_window'));
    }
};
