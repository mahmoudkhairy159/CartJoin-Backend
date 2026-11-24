<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_refund_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('subscription_invoices')->cascadeOnDelete();
            $table->string('capture_reference', 128);
            $table->string('refund_reference', 128)->unique();
            $table->decimal('amount', 10, 2);
            $table->string('reason', 1000);
            $table->foreignId('requested_by')->constrained('admins')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('admins')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'capture_reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_refund_reviews');
    }
};
