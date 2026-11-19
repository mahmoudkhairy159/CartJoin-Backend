<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_order_operations_commitments', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $t->unsignedBigInteger('order_id')->unique();
            $t->unsignedBigInteger('vendor_id');
            $t->unsignedBigInteger('target_id')->unique();
            $t->unsignedBigInteger('confirmation_fact_id')->nullable();
            $t->unsignedBigInteger('policy_id')->nullable();
            $t->unsignedBigInteger('acceptance_id')->nullable();
            $t->char('policy_hash', 64)->nullable();
            $t->unsignedTinyInteger('reason');
            $t->timestamp('confirmed_at')->nullable();
            $t->timestamp('due_at')->nullable();
            $t->timestamp('recorded_at');
            $t->index(['tenant_id', 'vendor_id', 'due_at'], 'operations_commitment_scope');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_order_operations_commitments');
    }
};
