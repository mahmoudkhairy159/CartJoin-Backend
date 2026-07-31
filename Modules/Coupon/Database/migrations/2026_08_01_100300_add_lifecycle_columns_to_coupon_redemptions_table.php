<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two gaps in the redemption lifecycle added by 042-coupon:
 *
 * 1. `status` transitions were untimestamped. The table is append-only
 *    (UPDATED_AT = null), so moving pending → confirmed → released left no
 *    trace of when it happened — and documentation/modules/coupon.md requires
 *    an audit trail of "every redemption (order, user, amount)".
 *
 * 2. Nothing stopped two redemption rows being written for the same
 *    (coupon, order). A retried order-placement call would claim the coupon's
 *    global usage slot twice. NULL order_id rows stay exempt (SQL treats
 *    NULLs as distinct in a unique index), which is what carts-without-orders
 *    need.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupon_redemptions', function (Blueprint $table) {
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('released_at')->nullable();

            $table->unique(['coupon_id', 'order_id'], 'coupon_redemptions_coupon_order_unique');
        });
    }

    public function down(): void
    {
        Schema::table('coupon_redemptions', function (Blueprint $table) {
            $table->dropUnique('coupon_redemptions_coupon_order_unique');
            $table->dropColumn(['confirmed_at', 'released_at']);
        });
    }
};
