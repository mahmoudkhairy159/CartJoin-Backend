<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `coupons` shipped with `created_by` morphs that nothing ever wrote — the
 * audit columns were dead. Adding the matching `updated_by` pair lets the
 * model adopt TracksUserActionsTrait (the same fix Faqs made in
 * 039-faqs-audit, REQ-039-002), which stamps both on create and updated_by
 * on every edit.
 *
 * documentation/modules/coupon.md requires an audit trail for "manual
 * deactivation" — that is unanswerable without knowing who deactivated it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->nullableMorphs('updated_by');
        });
    }

    public function down(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->dropMorphs('updated_by');
        });
    }
};
