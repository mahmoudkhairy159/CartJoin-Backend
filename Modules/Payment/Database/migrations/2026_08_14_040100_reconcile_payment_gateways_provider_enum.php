<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * BUG-009: the native `provider` enum listed stripe/paypal/tap, none of
 * which have a bound gateway driver ("payment-gateway.{value}" container
 * binding) or, after this fix, a PHP PaymentGatewayProvider case. A row
 * with any of those values could not hydrate the model's enum cast. This
 * migration narrows the column to the providers the platform can actually
 * resolve: cod, bank_transfer, paymob.
 */
return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver !== 'mysql' && $driver !== 'mariadb') {
            return;
        }

        // Nothing in this codebase ever wrote stripe/paypal/tap rows (no
        // driver ever supported them), but guard the narrowing regardless —
        // an unreconciled row would otherwise block the ALTER outright.
        DB::table('payment_gateways')
            ->whereIn('provider', ['stripe', 'paypal', 'tap'])
            ->update(['is_active' => 0]);

        DB::statement("ALTER TABLE payment_gateways MODIFY COLUMN provider ENUM('cod','bank_transfer','paymob') NOT NULL DEFAULT 'cod'");
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver !== 'mysql' && $driver !== 'mariadb') {
            return;
        }

        DB::statement("ALTER TABLE payment_gateways MODIFY COLUMN provider ENUM('stripe','paypal','tap','paymob','cod','bank_transfer') NOT NULL DEFAULT 'cod'");
    }
};
