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
        Schema::create('merchant_funding_rollout', function (Blueprint $t): void {
            $t->unsignedTinyInteger('id')->primary();
            $t->timestamp('recorded_at', 6);
        });
        DB::table('merchant_funding_rollout')->insert(['id' => 1, 'recorded_at' => now()->utc()->format('Y-m-d H:i:s.u')]);
        Schema::create('merchant_funding_observations', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedBigInteger('target_order_id')->nullable();
            $t->tinyInteger('event_kind');
            $t->unsignedBigInteger('source_id');
            $t->tinyInteger('state');
            $t->char('fingerprint', 64);
            $t->timestamp('recorded_at', 6);
            $t->unique(['tenant_id', 'event_kind', 'source_id'], 'merchant_funding_source_once');
            $t->index(['tenant_id', 'recorded_at', 'id'], 'merchant_funding_observed_time');
        });
        Schema::create('merchant_funding_observation_orders', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->foreignId('observation_id')->constrained('merchant_funding_observations')->cascadeOnDelete();
            $t->unsignedBigInteger('order_id');
            $t->unique(['tenant_id', 'observation_id', 'order_id'], 'merchant_funding_observed_child');
            $t->index(['tenant_id', 'order_id', 'observation_id'], 'merchant_funding_child_observation');
        });
        Schema::create('merchant_funding_receipts', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('order_id');
            $t->foreignId('observation_id')->constrained('merchant_funding_observations')->cascadeOnDelete();
            $t->timestamp('funded_at', 6);
            $t->timestamp('recorded_at', 6);
            $t->unique(['tenant_id', 'order_id'], 'merchant_first_funded_child');
            $t->index(['tenant_id', 'recorded_at'], 'merchant_funding_receipt_cutoff');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_funding_receipts');
        Schema::dropIfExists('merchant_funding_observation_orders');
        Schema::dropIfExists('merchant_funding_observations');
        Schema::dropIfExists('merchant_funding_rollout');
    }
};
