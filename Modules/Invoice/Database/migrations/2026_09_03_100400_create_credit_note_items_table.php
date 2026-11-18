<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_note_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('credit_note_id');
            $table->unsignedBigInteger('invoice_item_id')->nullable();
            $table->unsignedBigInteger('refund_item_id');
            $table->unsignedInteger('quantity');
            $table->decimal('amount', 12, 2);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->timestamps();

            $table->foreign('credit_note_id')->references('id')->on('credit_notes')->onDelete('cascade');
            $table->foreign('invoice_item_id', 'credit_note_items_invoice_item_fk')
                ->references('id')->on('invoice_items')
                ->nullOnDelete();
            $table->foreign('refund_item_id', 'credit_note_items_refund_item_fk')
                ->references('id')->on('refund_items')
                ->restrictOnDelete();

            $table->index('credit_note_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_note_items');
    }
};
