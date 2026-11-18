<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('credit_note_number', 100);
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('refund_id');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('grand_total', 12, 2);
            $table->timestamp('issued_at');
            $table->string('pdf_path')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onDelete('cascade');
            $table->foreign('invoice_id', 'credit_notes_invoice_fk')
                ->references('id')->on('invoices')
                ->restrictOnDelete();
            $table->foreign('refund_id', 'credit_notes_refund_fk')
                ->references('id')->on('refunds')
                ->restrictOnDelete();

            $table->unique(['tenant_id', 'credit_note_number']);
            $table->unique('refund_id');
            $table->index(['tenant_id', 'issued_at']);
            $table->index('invoice_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_notes');
    }
};
