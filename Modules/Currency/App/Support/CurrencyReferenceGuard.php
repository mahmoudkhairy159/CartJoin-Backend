<?php

declare(strict_types=1);

namespace Modules\Currency\App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Counts live references to a currency id across every table that declares a
 * restrict/delete-restrict FK to currencies.currency_id.
 */
final class CurrencyReferenceGuard
{
    /**
     * @var list<string>
     */
    private const REFERENCE_TABLES = [
        'tenant_settings',
        'countries',
        'orders',
        'payment_intents',
        'payments',
        'refunds',
        'gift_cards',
        'gift_card_transactions',
        'gift_card_reservations',
        'cart_gift_card_applications',
        'order_gift_card_redemptions',
        'loyalty_programs',
        'loyalty_redemption_reservations',
        'order_loyalty_redemptions',
        'wallet_accounts',
        'wallet_holds',
        'wallet_ledger_entries',
        'wallet_adjustment_requests',
        'order_wallet_payments',
        'wallet_audit_events',
        'settlements',
        'settlement_lines',
        'tenant_vendor_settlement_settings',
        'order_item_commissions',
        'commission_adjustments',
        'provider_rate_quotes',
    ];

    public static function referenceCount(int $currencyId): int
    {
        $total = 0;

        foreach (self::REFERENCE_TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'currency_id')) {
                continue;
            }

            $total += (int) DB::table($table)->where('currency_id', $currencyId)->count();
        }

        return $total;
    }
}
