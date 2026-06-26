<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();

            /* =========================
             * Core Currency Data
             * ========================= */
            $table->string('code', 10)
                ->comment('ISO 4217 currency code')
                ->unique();

            $table->string('symbol', 10)
                ->nullable()
                ->comment('Currency symbol (e.g., $, €, £)');

            $table->decimal('exchange_rate', 15, 6)
                ->default(1.000000)
                ->comment('Exchange rate relative to base currency (USD)');

            /* =========================
             * Audit
             * ========================= */
            $table->foreignId('created_by')->nullable()->index();
            $table->foreignId('updated_by')->nullable()->index();

            /* =========================
             * Status
             * ========================= */
            $table->unsignedTinyInteger('is_active')
                ->default(1)
                ->comment('0=Inactive, 1=Active')
                ->index();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('currencies');
    }
};
