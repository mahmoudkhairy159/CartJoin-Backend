<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buyer_order_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('buyer_id')->nullable()->constrained('users')->nullOnDelete();
            // Invoice is migrated after Order. Reads verify this saved association against both owners.
            $table->unsignedBigInteger('invoice_id');
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
            $table->uuid('request_key');
            $table->uuid('amendment_key')->unique();
            $table->foreignId('quantity_reduction_id')->nullable()->constrained('order_quantity_reductions')->nullOnDelete();
            $table->unsignedTinyInteger('version');
            $table->unsignedInteger('quantity');
            $table->string('reason', 500);
            $table->unsignedTinyInteger('decision')->default(1);
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('reviewed_by_id')->nullable()->constrained('tenant_admins')->nullOnDelete();
            $table->string('review_reason', 500)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'buyer_id', 'request_key'], 'buyer_change_request_identity');
            $table->index(['tenant_id', 'buyer_id', 'id'], 'buyer_change_request_buyer_feed');
            $table->index(['tenant_id', 'order_id', 'id'], 'buyer_change_request_order_feed');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buyer_order_change_requests');
    }
};
