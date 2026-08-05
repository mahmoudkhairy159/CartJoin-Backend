<?php

declare(strict_types=1);

namespace Modules\Commission\App\Queries;

use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Support\CommissionMath;

/**
 * Detailed vendor statement: commissions + adjustments in a window.
 */
final class VendorStatementQuery
{
    /**
     * @return array<string, mixed>
     */
    public function execute(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): array
    {
        $commissions = DB::table('order_item_commissions')
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('created_at')
            ->get();

        $adjustments = DB::table('commission_adjustments')
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('created_at')
            ->get();

        $gross = (string) $commissions->sum('commission_amount');
        $adj = (string) $adjustments->sum('amount');

        return [
            'tenant_id' => $tenantId,
            'vendor_id' => $vendorId,
            'currency_id' => $currencyId,
            'from' => $from,
            'to' => $to,
            'gross_commission' => CommissionMath::normalizeScale($gross),
            'adjustments_total' => CommissionMath::normalizeScale($adj),
            'net_commission' => CommissionMath::normalizeScale(bcadd($gross, $adj, 2)),
            'commissions' => $commissions->map(fn ($c): array => [
                'id' => $c->id,
                'order_item_id' => $c->order_item_id,
                'gross_amount' => CommissionMath::normalizeScale($c->gross_amount),
                'commission_amount' => CommissionMath::normalizeScale($c->commission_amount),
                'status' => $c->status,
                'resolution_source' => $c->resolution_source,
                'created_at' => $c->created_at,
            ])->all(),
            'adjustments' => $adjustments->map(fn ($a): array => [
                'id' => $a->id,
                'amount' => CommissionMath::normalizeScale($a->amount),
                'type' => $a->type,
                'reason' => $a->reason,
                'created_at' => $a->created_at,
            ])->all(),
        ];
    }
}
