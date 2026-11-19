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
        Schema::create('order_operations_rollout', function (Blueprint $t): void {
            $t->unsignedTinyInteger('id')->primary();
            $t->timestamp('recorded_at');
        });
        DB::table('order_operations_rollout')->insert(['id' => 1, 'recorded_at' => now()->utc()->toDateTimeString()]);
        Schema::create('order_operations_legacy_scopes', function (Blueprint $t): void {
            $t->foreignId('tenant_id')->primary()->constrained('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('orders');
            $t->timestamp('recorded_at');
        });
        foreach (DB::table('orders')->select('tenant_id')->selectRaw('COUNT(*) AS orders')->groupBy('tenant_id')->get() as $scope) {
            DB::table('order_operations_legacy_scopes')->insert(['tenant_id' => $scope->tenant_id,
                'orders' => $scope->orders, 'recorded_at' => now()->utc()->toDateTimeString()]);
        }
        Schema::create('order_operations_placements', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('order_id')->unique();
            $t->unsignedBigInteger('vendor_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedTinyInteger('initial_status');
            $t->tinyInteger('is_test')->default(0);
            $t->timestamp('occurred_at')->nullable();
            $t->timestamp('recorded_at');
            $t->index(['tenant_id', 'vendor_id', 'occurred_at'], 'operations_placement_scope');
        });
        Schema::create('order_operations_lifecycle', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('order_id');
            $t->unsignedBigInteger('history_id')->unique();
            $t->unsignedTinyInteger('from_status')->nullable();
            $t->unsignedTinyInteger('status');
            $t->unsignedTinyInteger('actor_kind');
            $t->tinyInteger('handoff_checked_none')->default(0);
            $t->tinyInteger('is_test')->default(0);
            $t->unsignedBigInteger('fulfillment_receipt_id')->nullable();
            $t->timestamp('occurred_at')->nullable();
            $t->timestamp('recorded_at');
            $t->index(['tenant_id', 'order_id', 'id'], 'operations_lifecycle_order');
            $t->index(['status', 'occurred_at', 'id'], 'operations_cancellation_events');
        });
        Schema::create('order_operations_invoice_bindings', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('order_id')->unique();
            $t->unsignedBigInteger('invoice_id');
            $t->tinyInteger('is_proven')->default(1);
            $t->timestamp('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_operations_invoice_bindings');
        Schema::dropIfExists('order_operations_lifecycle');
        Schema::dropIfExists('order_operations_placements');
        Schema::dropIfExists('order_operations_rollout');
        Schema::dropIfExists('order_operations_legacy_scopes');
    }
};
