<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_quantity_reductions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->unsignedBigInteger('actor_id');
            $table->uuid('command_id');
            $table->unsignedInteger('revision');
            $table->string('reason', 500);
            $table->char('fingerprint', 64);
            $table->json('lines');
            $table->decimal('amount', 10, 2);
            $table->unsignedTinyInteger('status');
            $table->timestamp('retry_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->uuid('abandon_command_id')->nullable();
            $table->unsignedBigInteger('abandoned_by_id')->nullable();
            $table->unsignedInteger('abandoned_revision')->nullable();
            $table->string('abandoned_reason', 500)->nullable();
            $table->timestamp('abandoned_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'order_id', 'command_id'], 'order_reductions_command_unique');
            $table->unique(['tenant_id', 'order_id', 'revision'], 'order_reductions_revision_unique');
            $table->unique(['tenant_id', 'order_id', 'abandon_command_id'], 'order_reductions_abandon_unique');
            $table->index(['tenant_id', 'retry_at', 'status'], 'order_reductions_retry_scope');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_quantity_reductions');
    }
};
