<?php

declare(strict_types=1);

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

            // ReturnStatus backed enum (tinyint 1-7) — the project's current
            // convention for status columns (see refunds.status).
            $table->unsignedTinyInteger('status')->default(1);

            $table->string('reason')->nullable();
            $table->text('notes')->nullable();

            // ReturnRefundMethod backed enum (tinyint 1-3).
            $table->unsignedTinyInteger('refund_method')->nullable();

            // Polymorphic approver — a tenant admin or a platform admin.
            $table->unsignedBigInteger('approved_by_id')->nullable();
            $table->string('approved_by_type')->nullable();
            $table->timestamp('approved_at')->nullable();

            $table->timestamp('rejected_at')->nullable();
            // Distinct from `reason`, which holds the customer's own words.
            $table->string('rejection_reason')->nullable();

            $table->unsignedBigInteger('exchange_order_id')->nullable();

            $table->timestamp('received_at')->nullable();
            $table->timestamp('restocked_at')->nullable();
            $table->timestamp('refunded_at')->nullable();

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
