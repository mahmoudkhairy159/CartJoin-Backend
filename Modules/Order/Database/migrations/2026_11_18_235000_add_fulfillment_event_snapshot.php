<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_fulfillment_receipts', fn (Blueprint $table) => $table->json('event_snapshot')->nullable());
    }

    public function down(): void
    {
        Schema::table('order_fulfillment_receipts', fn (Blueprint $table) => $table->dropColumn('event_snapshot'));
    }
};
