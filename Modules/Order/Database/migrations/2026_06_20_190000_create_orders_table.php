<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');

            $table->unsignedBigInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');

            // Direct vendor ownership. Checkout creates exactly one order per
            // vendor group, so every order belongs to at most one vendor.
            // NULL = tenant/platform-owned products (products.vendor_id IS
            // NULL, grouped under the 'tenant' key by OrderGroupingService).
            // Vendor migrates before Order (config('modules.module_order')),
            // so a real FK is safe here.
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->foreign('vendor_id')->references('id')->on('vendors')->nullOnDelete();

            // 079-multi-vendor-checkout: parent invoice, one per vendor-scoped
            // order created by one checkout. No FK constraint declared here —
            // `invoices` does not exist yet at this point in
            // config('modules.module_order') (Order runs before Invoice); the
            // constraint itself is added in Invoice's own
            // create_invoices_table migration once both tables exist.
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->index('invoice_id');

            $table->string('order_number');

            $table->enum('status', [
                'pending',
                'confirmed',
                'processing',
                'shipped',
                'delivered',
                'cancelled',
                'refund_requested',
                'refunded',
            ])->default('pending');

            $table->unsignedBigInteger('currency_id');
            $table->foreign('currency_id')->references('id')->on('currencies')->onDelete('restrict');

            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount_total', 12, 2)->default(0);

            $table->unsignedBigInteger('coupon_id')->nullable();
            $table->string('coupon_code')->nullable();
            $table->decimal('coupon_discount', 12, 2)->default(0);

            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('shipping_total', 12, 2)->default(0);
            $table->decimal('grand_total', 12, 2)->default(0);
            $table->decimal('refunded_total', 12, 2)->default(0);

            // T022 — tender breakdown: payable_total is the pre-tender payable
            // amount; gift_card_total + wallet_total + external_payment_due
            // must always sum to it. grand_total keeps its paid-by-customer meaning.
            $table->decimal('payable_total', 10, 2);
            $table->decimal('gift_card_total', 10, 2)->default(0);
            $table->decimal('wallet_total', 10, 2)->default(0);
            $table->decimal('external_payment_due', 10, 2)->default(0);

            $table->enum('payment_status', [
                'pending',
                'awaiting_confirmation',
                'pending_approval',
                'paid',
                'failed',
                'refunded',
                'partial_refund',
            ])->default('pending');
            $table->timestamp('paid_at')->nullable();

            $table->enum('shipping_status', [
                'pending',
                'processing',
                'shipped',
                'delivered',
                'returned',
            ])->default('pending');

            $table->text('notes')->nullable();
            // 079-multi-vendor-checkout: no longer unique — one checkout's
            // idempotency key is now shared by every vendor-split order it
            // produces (N>1 orders can legitimately carry the same key).
            // True idempotency dedup moved to invoices.idempotency_key
            // (unique per tenant), the actual once-per-checkout identity.
            // Retained here, non-unique, for per-order traceability only.
            $table->string('idempotency_key', 255)->nullable();
            $table->timestamp('placed_at')->nullable();

            $table->timestamps();

            $table->unique(['tenant_id', 'order_number']);
            $table->index('user_id', 'orders_user_id_idx');
            // Tenant, vendor and customer order lists default to newest first.
            $table->index(['tenant_id', 'status', 'created_at'], 'orders_tenant_status_created_idx');
            $table->index(['tenant_id', 'user_id', 'created_at'], 'orders_tenant_user_created_idx');
            $table->index(['tenant_id', 'vendor_id', 'created_at'], 'orders_tenant_vendor_created_idx');
            $table->index(['tenant_id', 'vendor_id', 'status', 'created_at'], 'orders_tenant_vendor_status_created_idx');
            $table->index(['tenant_id', 'payment_status', 'created_at'], 'orders_tenant_payment_created_idx');
            $table->index(['tenant_id', 'shipping_status', 'created_at'], 'orders_tenant_shipping_created_idx');
            // Sargable per-tenant-per-month order-number sequence COUNT
            // (CheckoutService::generateOrderNumbers).
            $table->index(['tenant_id', 'created_at']);
            $table->index('created_at', 'orders_admin_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
