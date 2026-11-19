<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_fulfillment_receipts', function (Blueprint $table): void {
            // Never reinterpret old second-resolution evidence as precise historical timing.
            $table->timestamp('precise_occurred_at', 6)->nullable();
            $table->timestamp('precise_recorded_at', 6)->nullable();
        });
        Schema::create('merchant_commerce_rollout', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->timestamp('recorded_at', 6);
        });
        DB::table('merchant_commerce_rollout')->insert(['id' => 1, 'recorded_at' => now('UTC')->format('Y-m-d H:i:s.u')]);
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_commerce_rollout');
        Schema::table('order_fulfillment_receipts', fn (Blueprint $table) => $table->dropColumn(['precise_occurred_at', 'precise_recorded_at']));
    }
};
