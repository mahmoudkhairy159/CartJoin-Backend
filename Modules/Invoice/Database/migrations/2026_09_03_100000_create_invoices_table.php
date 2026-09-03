<?php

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
            $table->string('invoiceable_type');
            $table->unsignedBigInteger('invoiceable_id');
            $table->unsignedBigInteger('user_id')->nullable();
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
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'issued_at']);
            $table->index(['invoiceable_type', 'invoiceable_id']);
            $table->index(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
