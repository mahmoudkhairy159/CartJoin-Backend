<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-relationship settlement schedule (data-model.md §1).
 *
 * One row per (tenant_id, vendor_id) captures the cadence/timezone/delay/
 * minimum that governs settlement generation for that relationship. Tenant
 * identity is always resolved from context, never the request body
 * (Constitution Principle I).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_vendor_settlement_settings', function (Blueprint $table) {
            $table->id();

            $table->foreignId('tenant_id')
                ->constrained('tenants')
                ->cascadeOnDelete();

            // Soft cross-module reference to the Vendor module (vendors table).
            $table->unsignedBigInteger('vendor_id');

            $table->foreignId('currency_id')
                ->constrained('currencies')
                ->restrictOnDelete();

            // SettlementCadence enum (int-backed): weekly=1, biweekly=2, monthly=3, manual=4.
            // @see \Modules\SettlementPayout\App\Enums\SettlementCadence
            $table->unsignedTinyInteger('cadence');

            // Valid IANA identifier, interpreted by SettlementPeriodResolver.
            $table->string('timezone');

            // Weekday 1-7 (weekly/biweekly) or month day 1-28 (monthly); null for manual.
            $table->unsignedTinyInteger('closing_day')->nullable();

            $table->unsignedSmallInteger('payout_delay_days')->default(0);

            // Non-negative payout threshold (decimal(12,2) to match the finance schema).
            $table->decimal('minimum_payout_amount', 12, 2)->default('0.00');

            // Boolean stored as unsignedTinyInteger (project convention).
            $table->unsignedTinyInteger('is_enabled')->default(1);

            $table->timestamps();

            // One schedule per tenant/vendor relationship.
            $table->unique(['tenant_id', 'vendor_id']);
            $table->index(['tenant_id', 'is_enabled']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_vendor_settlement_settings');
    }
};
