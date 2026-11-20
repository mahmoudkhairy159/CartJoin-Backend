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
        Schema::create('settlement_currency_wind_downs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('vendor_id');
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('timezone', 64);
            $table->unsignedSmallInteger('payout_delay_days');
            $table->dateTime('retired_at');
            $table->unique(['tenant_id', 'vendor_id', 'currency_id'], 'settlement_wind_down_owner');
        });
    }

    public function down(): void
    {
        if (DB::table('settlement_currency_wind_downs')->exists()) {
            throw new RuntimeException('Rolling back would remove recorded settlement currency wind-down terms.');
        }

        Schema::dropIfExists('settlement_currency_wind_downs');
    }
};
