<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupon_redemptions', function (Blueprint $table) {
            // Invoice migrates after Coupon. The reservation transaction checks
            // the invoice's existence and ownership before writing this reference.
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->string('coupon_code', 64)->nullable();
            $table->decimal('shipping_discount_amount', 10, 2)->default('0.00');
            $table->unsignedTinyInteger('first_order_only')->default(0);
            $table->unique('invoice_id', 'coupon_redemptions_invoice_unique');
            $table->index(['tenant_id', 'user_id', 'first_order_only', 'status'], 'coupon_redemptions_first_order_index');
        });
    }

    public function down(): void
    {
        Schema::table('coupon_redemptions', function (Blueprint $table) {
            $table->dropUnique('coupon_redemptions_invoice_unique');
            $table->dropIndex('coupon_redemptions_first_order_index');
            $table->dropColumn(['invoice_id', 'currency_id', 'coupon_code', 'shipping_discount_amount', 'first_order_only']);
        });
    }
};
