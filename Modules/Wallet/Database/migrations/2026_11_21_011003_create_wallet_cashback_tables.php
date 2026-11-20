<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_cashback_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->unsignedSmallInteger('basis_points');
            $table->unsignedBigInteger('after_order_id');
            $table->unsignedBigInteger('changed_by');
            $table->timestamps();
            $table->index(['tenant_id', 'currency_id', 'after_order_id'], 'wallet_cashback_policy_order_idx');
        });
        Schema::create('wallet_cashback_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('policy_id')->constrained('wallet_cashback_policies')->restrictOnDelete();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedSmallInteger('basis_points');
            $table->unsignedTinyInteger('status')->default(1);
            $table->decimal('expected_amount', 10, 2)->default('0.00');
            $table->decimal('posted_amount', 10, 2)->default('0.00');
            $table->unsignedInteger('posting_version')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'order_id']);
            $table->index(['tenant_id', 'user_id', 'id'], 'wallet_cashback_customer_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_cashback_grants');
        Schema::dropIfExists('wallet_cashback_policies');
    }
};
