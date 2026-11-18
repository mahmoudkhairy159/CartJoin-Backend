<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
 * the thing out of step.
 *
 * `ALTER TABLE … MODIFY` is MySQL-only syntax. Issuing it unconditionally
 * aborted the whole migration run on the in-memory SQLite connection the test
 * suite uses (`SQLSTATE[HY000]: near "MODIFY": syntax error`), so *every*
 * feature test failed before its body ran. MySQL keeps the raw statement so
 * the column definition matches `commission_rules.type` exactly; other
 * drivers get the equivalent through the Schema builder, which Laravel 12
 * supports natively without doctrine/dbal. SQLite has no ENUM type — it
 * stores the same strings in a TEXT column — so a plain string column is the
 * faithful equivalent there. Driver guard mirrors
 * `Modules/Wallet/.../add_wallet_financial_invariants.php`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `order_item_commissions` MODIFY `commission_type` ENUM('percentage', 'fixed') NOT NULL DEFAULT 'percentage'");

            return;
        }

        Schema::table('order_item_commissions', function (Blueprint $table): void {
            $table->string('commission_type', 20)->default('percentage')->change();
        });
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `order_item_commissions` MODIFY `commission_type` TINYINT UNSIGNED NOT NULL DEFAULT 1');

            return;
        }

        Schema::table('order_item_commissions', function (Blueprint $table): void {
            $table->unsignedTinyInteger('commission_type')->default(1)->change();
        });
    }
};
