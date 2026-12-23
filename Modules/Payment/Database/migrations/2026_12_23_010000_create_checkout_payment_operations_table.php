<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checkout_payment_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            // Ordered module migrations run Payment before Invoice.
            $table->unsignedBigInteger('invoice_id');
            $table->unique(['tenant_id', 'invoice_id'], 'checkout_payment_invoice');
            $table->uuid('reference')->unique();
            $table->unsignedTinyInteger('provider')->nullable();
            $table->unsignedTinyInteger('apple_pay')->default(0);
            $table->decimal('amount', 12, 2);
            $table->foreignId('payment_intent_id')->nullable()->unique()->constrained('payment_intents')->restrictOnDelete();
            $table->timestamp('blocked_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'blocked_at', 'payment_intent_id', 'created_at'], 'checkout_payment_pending');
            $table->index(['tenant_id', 'notified_at', 'created_at'], 'checkout_payment_notices');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkout_payment_operations');
    }
};
