<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_capture_failures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_item_id');
            $table->unsignedBigInteger('vendor_id');
            $table->unsignedBigInteger('category_id')->nullable();
            $table->json('resolved_rate')->nullable();
            $table->string('failure_class');
            $table->string('failure_reason');
            $table->timestamp('last_attempt_at')->useCurrent();
            $table->timestamps();
            $table->unique(['tenant_id', 'order_item_id'], 'commission_capture_failure_item_unique');
            $table->index(['last_attempt_at', 'id'], 'commission_capture_failure_retry_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_capture_failures');
    }
};
