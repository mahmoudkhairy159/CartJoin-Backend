<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * AUTH-001 — immutable vendor-ownership snapshot on order_items.
 *
 * Refund (and Commission/SettlementPayout/Reports) previously derived
 * historical vendor ownership by joining the *current*, mutable/deletable
 * Product row (`order_items.product_id -> products.vendor_id`). A
 * hard-deleted or reassigned product silently changed who could see a
 * historical financial record. CheckoutService now writes vendor_id at
 * order placement; this backfills existing rows from the current product
 * join as a best-effort migration (Owned by Refund deliberately — see
 * 2026_08_03_220700_add_refund_caches_to_orders_and_order_items.php for the
 * same precedent; Modules/Order migrations are not reopened).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('vendor_id')->nullable()->after('product_id');
            $table->index(['tenant_id', 'vendor_id'], 'order_items_tenant_vendor_idx');
        });

        // Best-effort backfill for rows written before this column existed,
        // written portably (no cross-database UPDATE...JOIN syntax) since
        // the test suite runs this migration on SQLite. New rows are always
        // written with vendor_id by CheckoutService.
        DB::table('order_items')
            ->whereNull('vendor_id')
            ->whereNotNull('product_id')
            ->orderBy('id')
            ->chunkById(500, function ($items): void {
                $vendorIdsByProduct = DB::table('products')
                    ->whereIn('id', $items->pluck('product_id')->unique())
                    ->pluck('vendor_id', 'id');

                foreach ($items as $item) {
                    $vendorId = $vendorIdsByProduct->get($item->product_id);

                    if ($vendorId !== null) {
                        DB::table('order_items')->where('id', $item->id)->update(['vendor_id' => $vendorId]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropIndex('order_items_tenant_vendor_idx');
            $table->dropColumn('vendor_id');
        });
    }
};
