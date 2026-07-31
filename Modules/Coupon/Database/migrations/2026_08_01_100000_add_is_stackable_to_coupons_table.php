<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * REQ-042-006 — close the cross-module schema-drift bug.
 *
 * Modules\Pricing's CouponStage has been reading `is_stackable` since
 * 036-pricing-audit against a column that never existed in any migration,
 * falling back to `?? true`. Coupon owns the column, so Coupon adds it.
 *
 * The default is `true`, not `false`: every coupon created before this
 * migration behaved as stackable (that was the `?? true` fallback), and
 * plan.md constrains this feature to preserve CouponStage's observable
 * pricing behaviour rather than silently un-stack existing coupons.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->unsignedTinyInteger('is_stackable')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->dropColumn('is_stackable');
        });
    }
};
