<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('invoice_number', 100);
            // InvoiceSeries string-backed enum: standard, credit_note, proforma
            $table->string('series', 20)->default('standard');
            // 079-multi-vendor-checkout: nullable — an invoice's Order children
            // are now linked via orders.invoice_id (a plain one-to-many FK,
            // added below once this table exists), not this polymorphic pair.
            // Retained only for a future non-Order invoiceable (e.g. Subscription).
            $table->string('invoiceable_type')->nullable();
            $table->unsignedBigInteger('invoiceable_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            // 079-multi-vendor-checkout: the once-per-checkout idempotency
            // identity — replaces orders.idempotency_key's former unique
            // constraint now that one checkout produces N orders sharing one
            // key. Nullable because not every invoice is checkout-originated
            // forever (future invoiceable types may not carry one).
            $table->string('idempotency_key', 255)->nullable();
            $table->unsignedBigInteger('currency_id');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('discount_total', 12, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('shipping_total', 12, 2)->default(0);
            $table->decimal('grand_total', 12, 2);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->json('billing_snapshot')->nullable();
            $table->json('issuer_snapshot')->nullable();
            // InvoiceStatus int-backed enum: draft=1, issued=2, paid=3,
            // partially_paid=4, cancelled=5, credited=6, partially_credited=7
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('pdf_path')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->foreign('currency_id', 'invoices_currency_fk')
                ->references('id')->on('currencies')
                ->restrictOnDelete();
            $table->foreign('user_id', 'invoices_user_fk')
                ->references('id')->on('users')
                ->nullOnDelete();

            $table->unique(['tenant_id', 'invoice_number']);
            // Scoped by buyer as well as tenant — checkout's idempotency
            // contract is per (tenant, user, key); a second buyer reusing
            // another buyer's key must get their own invoice, never the
            // first buyer's. Mirrors InvoiceService::issueForOrders().
            $table->unique(['tenant_id', 'user_id', 'idempotency_key'], 'invoices_tenant_user_idempotency_unique');
            $table->index(['tenant_id', 'created_at'], 'invoices_tenant_created_idx');
            $table->index('created_at', 'invoices_admin_created_idx');
            $table->index(['tenant_id', 'status', 'created_at'], 'invoices_tenant_status_created_idx');
            $table->index(['tenant_id', 'issued_at']);
            $table->index(['invoiceable_type', 'invoiceable_id']);
            $table->index(['tenant_id', 'user_id', 'issued_at'], 'invoices_tenant_user_issued_idx');
        });

        // 079-multi-vendor-checkout: orders.invoice_id, payments.invoice_id,
        // and payment_intents.invoice_id are added (unconstrained) by
        // Order's and Payment's own migrations, all of which run before
        // Invoice per config('modules.module_order') — invoices did not
        // exist yet at that point. All three constraints are added here
        // instead, now that every table exists.
        //
        // All three are RESTRICT, never CASCADE: orders, payments and
        // payment intents are financial ledger rows and must never vanish
        // as a side effect of an invoice delete (refunds/credit_notes
        // already restrict for the same reason).
        Schema::table('orders', function (Blueprint $table) {
            $table->foreign('invoice_id', 'orders_invoice_fk')
                ->references('id')->on('invoices')
                ->restrictOnDelete();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreign('invoice_id', 'payments_invoice_fk')
                ->references('id')->on('invoices')
                ->restrictOnDelete();
        });

        Schema::table('payment_intents', function (Blueprint $table) {
            $table->foreign('invoice_id', 'payment_intents_invoice_fk')
                ->references('id')->on('invoices')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payment_intents', function (Blueprint $table) {
            $table->dropForeign('payment_intents_invoice_fk');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign('payments_invoice_fk');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign('orders_invoice_fk');
        });

        Schema::dropIfExists('invoices');
    }
};
