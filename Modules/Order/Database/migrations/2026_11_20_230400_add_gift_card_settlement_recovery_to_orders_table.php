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
            $table->unsignedTinyInteger('gift_card_settlement_attempts')->default(0);
            $table->timestamp('gift_card_settlement_retry_at')->nullable();
            $table->timestamp('gift_card_settlement_blocked_at')->nullable();
            $table->string('gift_card_settlement_error', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn([
                'gift_card_settlement_attempts', 'gift_card_settlement_retry_at',
                'gift_card_settlement_blocked_at', 'gift_card_settlement_error',
            ]);
        });
    }
};
