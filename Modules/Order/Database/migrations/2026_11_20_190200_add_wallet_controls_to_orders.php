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
            $table->timestamp('settlement_requested_at')->nullable();
            $table->timestamp('wallet_settlement_blocked_at')->nullable();
            $table->string('wallet_settlement_error', 80)->nullable();
            $table->index(['tenant_id', 'settlement_completed_at', 'settlement_requested_at'], 'orders_settlement_recovery');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_settlement_recovery');
            $table->dropColumn(['settlement_requested_at', 'wallet_settlement_blocked_at', 'wallet_settlement_error']);
        });
    }
};
