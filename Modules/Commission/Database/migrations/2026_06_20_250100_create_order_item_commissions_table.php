<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_item_commissions', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_item_id');
            $table->unsignedBigInteger('vendor_id');

            $table->decimal('gross_amount', 12, 2);
            $table->decimal('commission_base_amount', 12, 2)->default('0.00');
            $table->decimal('commission_amount', 12, 2);
            $table->unsignedTinyInteger('commission_type')->default(1);
            $table->decimal('commission_value', 10, 2)->default('0.00');
            $table->unsignedBigInteger('commission_rule_id')->nullable();

            $table->string('resolution_source', 30)->default('config_default');
            $table->json('resolution_trace')->nullable();
            $table->json('base_components')->nullable();

            $table->unsignedBigInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');

            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamp('settled_at')->nullable();

            // A fixed rule has no percentage — nullable.
            $table->decimal('commission_percentage', 5, 2)->nullable();

            $table->timestamp('created_at')->useCurrent();

            // Capture idempotency, enforced by the database.
            // The row is write-once, so partial duplicates must be impossible.
            $table->unique(['tenant_id', 'order_item_id']);

            $table->index(['tenant_id', 'vendor_id']);
            $table->index(['order_id']);
            $table->index(['order_item_id']);
            $table->index(['tenant_id', 'vendor_id', 'status']);
            $table->index(['tenant_id', 'currency_id', 'created_at']);
            $table->index(['commission_rule_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_item_commissions');
    }
};
