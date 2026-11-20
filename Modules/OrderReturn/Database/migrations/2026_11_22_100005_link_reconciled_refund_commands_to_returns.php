<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('return_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('reconciled_refund_command_id')->nullable();
            $table->unsignedBigInteger('reconciled_refund_id')->nullable();
            $table->unique('reconciled_refund_command_id', 'return_reconciled_refund_unique');
        });
    }

    public function down(): void
    {
        Schema::table('return_requests', function (Blueprint $table): void {
            $table->dropUnique('return_reconciled_refund_unique');
            $table->dropColumn(['reconciled_refund_command_id', 'reconciled_refund_id']);
        });
    }
};
