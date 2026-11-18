<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_delivery_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->timestamp('due_at');
            $table->timestamp('available_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('skipped_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->string('last_error_class', 180)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'order_id'], 'review_delivery_order_unique');
            $table->index(['tenant_id', 'sent_at', 'skipped_at', 'available_at', 'id'], 'review_delivery_due');
            $table->foreign(['order_id', 'tenant_id'], 'review_delivery_order_fk')
                ->references(['id', 'tenant_id'])->on('orders')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_delivery_requests');
    }
};
