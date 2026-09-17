<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * `order_item_commissions.commission_type` was declared `unsignedTinyInteger`
 * while `Modules\Commission\App\Models\OrderItemCommission` casts it through
 * the STRING-backed `CommissionRuleType` enum (`'percentage'`/`'fixed'`) —
 * the same enum `commission_rules.type` uses, which is a real MySQL `ENUM`
 * column of strings. `CreateOrderItemCommissionAction` writes
 * `$rate->type->value` (a string) into this column on every real commission
 * capture, which throws `SQLSTATE[HY000]: 1366 Incorrect integer value:
 * 'percentage'` — this has never surfaced in production because the table
 * has been empty since it was created; it surfaced seeding a real showcase
 * commission row for the first time.
 *
 * The frontend (`commission.model.ts`) already types this field as a string
 * (`'percentage' | 'fixed'`), so the column — not the enum/action/model — is
 * the thing out of step. Matches `commission_rules.type`'s exact column
 * definition for consistency. Raw SQL avoids a doctrine/dbal dependency for
 * a plain column-type change (same reasoning as the `products.weight_unit`
 * fix in Modules/Product).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE `order_item_commissions` MODIFY `commission_type` ENUM('percentage', 'fixed') NOT NULL DEFAULT 'percentage'");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `order_item_commissions` MODIFY `commission_type` TINYINT UNSIGNED NOT NULL DEFAULT 1');
    }
};
