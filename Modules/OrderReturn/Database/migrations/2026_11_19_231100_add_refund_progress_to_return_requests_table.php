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
            $table->unsignedTinyInteger('refund_progress')->nullable();
            $table->string('refund_requested_by_type')->nullable();
            $table->unsignedBigInteger('refund_requested_by_id')->nullable();
            $table->unsignedTinyInteger('refund_attempts')->default(0);
            $table->timestamp('refund_next_attempt_at')->nullable();
            $table->index(['tenant_id', 'refund_progress', 'refund_next_attempt_at'], 'return_refund_work');
        });
    }

    public function down(): void
    {
        Schema::table('return_requests', function (Blueprint $table): void {
            $table->dropIndex('return_refund_work');
            $table->dropColumn(['refund_progress', 'refund_requested_by_type', 'refund_requested_by_id',
                'refund_attempts', 'refund_next_attempt_at']);
        });
    }
};
