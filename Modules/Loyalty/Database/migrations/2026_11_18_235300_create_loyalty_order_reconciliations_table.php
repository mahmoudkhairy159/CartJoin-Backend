<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_order_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedTinyInteger('test_delivery_seen')->default(0);
            $table->char('source_hash', 64);
            $table->char('processed_hash', 64)->nullable();
            $table->timestamp('earning_completed_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('completed_at')->nullable();
            $table->string('last_error_class', 180)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'order_id'], 'loyalty_order_reconciliation_unique');
            $table->index(['tenant_id', 'completed_at', 'available_at', 'id'], 'loyalty_order_reconciliation_due');
            $table->foreign(['order_id', 'tenant_id'], 'loyalty_order_reconciliation_owner_fk')
                ->references(['id', 'tenant_id'])->on('orders')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_order_reconciliations');
    }
};
