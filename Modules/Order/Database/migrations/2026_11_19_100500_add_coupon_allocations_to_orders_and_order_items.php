<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->decimal('coupon_shipping_discount', 12, 2)->nullable();
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->decimal('checkout_base_total', 12, 2)->nullable();
            $table->decimal('checkout_line_discount', 12, 2)->nullable();
            $table->decimal('checkout_tax_total', 12, 2)->nullable();
            $table->decimal('coupon_discount', 12, 2)->nullable();
            $table->decimal('tenant_coupon_funding', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn(['checkout_base_total', 'checkout_line_discount', 'checkout_tax_total', 'coupon_discount', 'tenant_coupon_funding']);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn('coupon_shipping_discount');
        });
    }
};
