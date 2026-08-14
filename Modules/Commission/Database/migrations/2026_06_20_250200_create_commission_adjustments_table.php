<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_adjustments', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('vendor_id');

            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('order_item_id')->nullable();
            $table->unsignedBigInteger('refund_id')->nullable();
            $table->unsignedBigInteger('order_item_commission_id')->nullable();

            $table->unsignedTinyInteger('type')->default(5);

            $table->unsignedBigInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');

            $table->decimal('amount', 12, 2);
            $table->text('reason')->nullable();

            $table->json('metadata')->nullable();

            $table->nullableMorphs('actor');

            $table->timestamp('created_at')->useCurrent();

            // Refund reversal idempotency — at most one adjustment per
            // (refund, order item) pair.
            $table->unique(['refund_id', 'order_item_id']);

            $table->index(['tenant_id', 'vendor_id']);
            $table->index(['tenant_id', 'vendor_id', 'created_at']);
            $table->index(['order_item_commission_id']);
            $table->index(['order_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_adjustments');
    }
};
