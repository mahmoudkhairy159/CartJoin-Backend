<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('coupon_id');
            $table->foreign('coupon_id')->references('id')->on('coupons')->onDelete('cascade');

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();

            $table->decimal('discount_amount', 10, 2)->default(0);

            // Redemption lifecycle: pending -> confirmed -> released.
            $table->string('status', 20)->default('pending');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('released_at')->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index(['coupon_id', 'user_id']);
            $table->index(['tenant_id', 'order_id']);
            $table->index(['coupon_id', 'user_id', 'status'], 'coupon_redemptions_usage_index');

            // At most one redemption row per (coupon, order); NULL order_id
            // rows (carts without orders) stay exempt.
            $table->unique(['coupon_id', 'order_id'], 'coupon_redemptions_coupon_order_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_redemptions');
    }
};
