<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settlements', function (Blueprint $table): void {
            $table->dateTime('balance_rolled_forward_at')->nullable();
            $table->unsignedBigInteger('balance_rolled_forward_by_id')->nullable();
            $table->text('balance_roll_forward_reason')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('settlements')->whereNotNull('balance_rolled_forward_at')->exists()) {
            throw new RuntimeException('Rolling back would remove recorded balance roll-forward decisions.');
        }

        Schema::table('settlements', function (Blueprint $table): void {
            $table->dropColumn(['balance_rolled_forward_at', 'balance_rolled_forward_by_id', 'balance_roll_forward_reason']);
        });
    }
};
