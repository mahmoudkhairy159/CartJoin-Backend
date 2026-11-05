<?php

declare(strict_types=1);

namespace Modules\Commission\App\Queries;

use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Support\CommissionMath;
use Modules\Vendor\App\Models\Vendor;

/**
 * Commission grouped by vendor for a tenant.
 */
final class CommissionByVendorQuery
{
    /**
     * @return list<array<string, mixed>>
     */
    public function execute(int $tenantId, ?string $from = null, ?string $to = null): array
    {
        $query = DB::table('order_item_commissions')
            ->where('tenant_id', $tenantId)
            ->select(
                'vendor_id',
                DB::raw('COUNT(*) as commission_count'),
                DB::raw('SUM(commission_amount) as gross_commission'),
                DB::raw('SUM(commission_base_amount) as gross_base')
            )
            ->groupBy('vendor_id');

        if ($from !== null && $to !== null) {
            $query->whereBetween('created_at', [$from, $to]);
        }

        $rows = $query->get();

        // Display-only enrichment: one bounded lookup for the (few) vendors in
        // the result set, so report rows carry a readable vendor name instead
        // of a bare `vendor_id`. `null` when the vendor row is gone.
        $vendorNames = Vendor::query()
            ->whereIn('id', $rows->pluck('vendor_id'))
            ->with('translations')
            ->get()
            ->mapWithKeys(fn (Vendor $vendor): array => [$vendor->id => $vendor->name]);

        return $rows->map(fn ($row): array => [
            'vendor_id' => $row->vendor_id,
            'vendor_name' => $vendorNames[$row->vendor_id] ?? null,
            'commission_count' => (int) $row->commission_count,
            'gross_commission' => CommissionMath::normalizeScale($row->gross_commission),
            'gross_base' => CommissionMath::normalizeScale($row->gross_base),
        ])->all();
    }
}
