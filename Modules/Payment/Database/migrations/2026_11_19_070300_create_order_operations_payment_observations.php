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
        Schema::create('order_operations_payment_rollout', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->timestamp('recorded_at', 6);
        });
        DB::table('order_operations_payment_rollout')->insert(['id' => 1, 'recorded_at' => now()->utc()->format('Y-m-d H:i:s.u')]);
        Schema::create('order_operations_payment_observations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            // Historical source IDs deliberately survive payment/intent deletion.
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('payment_intent_id')->nullable();
            $table->unsignedBigInteger('currency_id');
            $table->tinyInteger('is_test');
            $table->tinyInteger('source_valid');
            $table->tinyInteger('capture_observed');
            $table->tinyInteger('capture_unknown');
            $table->timestamp('paid_at', 6)->nullable();
            $table->timestamp('recorded_at', 6);
            $table->char('fingerprint', 64);
            $table->unique(['tenant_id', 'payment_id', 'fingerprint'], 'operations_payment_observation_unique');
            $table->index(['tenant_id', 'order_id', 'recorded_at'], 'operations_payment_order_time');
            $table->index(['tenant_id', 'invoice_id', 'recorded_at'], 'operations_payment_invoice_time');
            $table->index(['tenant_id', 'payment_id', 'recorded_at'], 'operations_payment_source_time');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_operations_payment_observations');
        Schema::dropIfExists('order_operations_payment_rollout');
    }
};
