<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * REQ-042-004 — the redemption lifecycle needs a status column.
 *
 * `CouponRedemption` already lists `status` in $fillable and
 * CouponRedemptionFilter already filters on it, but no migration ever
 * created the column (verified against
 * 2026_06_20_170300_create_coupon_redemptions_table.php).
 *
 * Existing rows predate the lifecycle and represent completed redemptions,
 * so they default to `confirmed` via the backfill below; new rows default
 * to `pending`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupon_redemptions', function (Blueprint $table) {
            $table->string('status', 20)->default('pending');
            $table->index(['coupon_id', 'user_id', 'status'], 'coupon_redemptions_usage_index');
        });

        // Rows created before the lifecycle existed were only ever written on
        // successful redemption — treat them as confirmed, not pending.
        DB::table('coupon_redemptions')->update(['status' => 'confirmed']);
    }

    public function down(): void
    {
        Schema::table('coupon_redemptions', function (Blueprint $table) {
            $table->dropIndex('coupon_redemptions_usage_index');
            $table->dropColumn('status');
        });
    }
};
