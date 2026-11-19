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
            $table->timestamp('cancellation_refund_requested_at')->nullable();
            $table->timestamp('cancellation_refund_retry_at')->nullable();
            $table->timestamp('cancellation_refund_allocated_at')->nullable();
            $table->decimal('late_cancellation_capture_amount', 10, 2)->nullable();
            $table->index(['tenant_id', 'cancellation_refund_retry_at', 'id'], 'orders_cancellation_refund_due');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_cancellation_refund_due');
            $table->dropColumn([
                'cancellation_refund_requested_at',
                'cancellation_refund_retry_at',
                'cancellation_refund_allocated_at',
                'late_cancellation_capture_amount',
            ]);
        });
    }
};
