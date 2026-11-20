<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refund_commands', function (Blueprint $table): void {
            $table->char('payload_fingerprint', 64)->nullable();
        });
        Schema::table('refunds', function (Blueprint $table): void {
            $table->uuid('wallet_ledger_public_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('refunds', fn (Blueprint $table) => $table->dropColumn('wallet_ledger_public_id'));
        Schema::table('refund_commands', fn (Blueprint $table) => $table->dropColumn('payload_fingerprint'));
    }
};
