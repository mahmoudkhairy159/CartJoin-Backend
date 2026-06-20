<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('return_requests', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            // Soft cross-module references — keep snapshot integrity
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('user_id')->nullable();

            $table->string('return_number');

            $table->enum('status', [
                'pending',
                'approved',
                'rejected',
                'received',
                'restocked',
                'refunded',
                'exchanged',
            ])->default('pending');

            $table->string('reason')->nullable();
            $table->text('notes')->nullable();

            $table->enum('refund_method', ['original_payment', 'store_credit', 'exchange'])->nullable();

            $table->unsignedBigInteger('approved_by_id')->nullable();
            $table->unsignedBigInteger('exchange_order_id')->nullable();

            $table->timestamp('received_at')->nullable();
            $table->timestamp('restocked_at')->nullable();

            $table->timestamps();

            $table->unique(['tenant_id', 'return_number']);
            $table->index(['tenant_id', 'order_id']);
            $table->index(['tenant_id', 'user_id']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_requests');
    }
};
