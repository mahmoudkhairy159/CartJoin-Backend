<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BE-1 money precision: `credit_notes.shipping_total` joins the other
 * credit-note money columns at DECIMAL(12,2); it was the lone (10,2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('credit_notes', function (Blueprint $table): void {
            $table->decimal('shipping_total', 12, 2)->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('credit_notes', function (Blueprint $table): void {
            $table->decimal('shipping_total', 10, 2)->default(0)->change();
        });
    }
};
