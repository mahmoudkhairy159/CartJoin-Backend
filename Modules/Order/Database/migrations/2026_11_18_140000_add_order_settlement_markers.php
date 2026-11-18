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
            $table->timestamp('settlement_completed_at')->nullable();
            $table->timestamp('settlement_review_at')->nullable();
            $table->index(['tenant_id', 'settlement_review_at'], 'orders_settlement_review');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_settlement_review');
            $table->dropColumn(['settlement_completed_at', 'settlement_review_at']);
        });
    }
};
