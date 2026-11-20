<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BE-2 item 3: order-cancellation credit notes are not driven by any refund
 * row, so `credit_note_items.refund_item_id` becomes nullable. The RESTRICT
 * FK stays for the rows that do reference a refund item.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('credit_note_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('refund_item_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('credit_note_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('refund_item_id')->nullable(false)->change();
        });
    }
};
