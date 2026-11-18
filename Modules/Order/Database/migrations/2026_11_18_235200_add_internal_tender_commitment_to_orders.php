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
            // Historical combined discounts cannot be decomposed reliably.
            $table->decimal('loyalty_discount_total', 10, 2)->nullable();
            $table->timestamp('internal_tenders_committed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn([
            'loyalty_discount_total', 'internal_tenders_committed_at',
        ]));
    }
};
