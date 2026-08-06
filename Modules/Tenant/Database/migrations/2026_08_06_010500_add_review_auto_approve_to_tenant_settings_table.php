<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the `review_auto_approve` per-tenant setting consumed by the Review
 * module (REQ-071-002): when true, a freshly submitted review is published
 * immediately (`approved`); when false (default), it waits in `pending` for a
 * Tenant Admin to moderate.
 *
 * The doc's `documentation/modules/review.md` claimed this column already
 * existed; it did not. The naming mirrors the already-real
 * `vendor_product_auto_publish` column above for consistency.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_settings', function (Blueprint $table): void {
            // Pre-moderation is the safer default, and matches the reviews
            // table's own `status` default of `pending`.
            $table->unsignedTinyInteger('review_auto_approve')->default(0)->after('vendor_product_auto_publish');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_settings', function (Blueprint $table): void {
            $table->dropColumn('review_auto_approve');
        });
    }
};
