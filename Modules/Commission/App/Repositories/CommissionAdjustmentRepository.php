<?php

declare(strict_types=1);

namespace Modules\Commission\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Support\SettlementSourceWindow;

class CommissionAdjustmentRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return CommissionAdjustment::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function lockTenantForPosting(int $tenantId): void
    {
        abort_if(DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first() === null, 404);
    }

    public function findForManualRequest(int $tenantId, string $key, string $hash): ?CommissionAdjustment
    {
        $adjustments = CommissionAdjustment::query()->where('tenant_id', $tenantId)->whereNull('refund_id');
        $posted = (clone $adjustments)->where('request_key_hash', $hash)->lockForUpdate()->first();
        if ($posted !== null) {
            return $posted;
        }

        // Older Admin clients stored the request key only in metadata.
        return $adjustments->whereNull('request_key_hash')->where('metadata->idempotency_key', $key)
            ->orderBy('id')->lockForUpdate()->cursor()
            ->first(fn (CommissionAdjustment $row): bool => ($row->metadata['idempotency_key'] ?? null) === $key);
    }

    /** @return array<int, string> Signed reversal amounts keyed by refund. */
    public function reversalsForOriginal(OrderItemCommission $original): array
    {
        return CommissionAdjustment::query()->where('tenant_id', $original->tenant_id)
            ->where('vendor_id', $original->vendor_id)->where('currency_id', $original->currency_id)
            ->where('order_item_commission_id', $original->id)->where('order_id', $original->order_id)
            ->where('order_item_id', $original->order_item_id)->whereNotNull('refund_id')
            ->whereIn('type', CommissionAdjustmentType::systemOnly())->where('amount', '<', 0)
            ->pluck('amount', 'refund_id')->all();
    }

    public function existsForRefundItem(int $tenantId, int $refundId, int $orderItemId): bool
    {
        return CommissionAdjustment::where('tenant_id', $tenantId)->where('refund_id', $refundId)
            ->where('order_item_id', $orderItemId)
            ->exists();
    }

    public function recordedRefunds(int $tenantId, int $vendorId, int $currencyId, array $refundIds): array
    {
        return CommissionAdjustment::query()->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->where('currency_id', $currencyId)
            ->whereIntegerInRaw('refund_id', $refundIds)->whereIn('type', CommissionAdjustmentType::systemOnly())
            ->where('amount', '<', 0)->get(['refund_id', 'order_item_id'])
            ->mapWithKeys(fn (CommissionAdjustment $adjustment): array => [$adjustment->refund_id.':'.$adjustment->order_item_id => true])
            ->all();
    }

    public function forSettlement(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): Builder
    {
        return $this->forReporting($tenantId, $vendorId, $currencyId, $from, $to);
    }

    public function forReporting(?int $tenantId, ?int $vendorId, ?int $currencyId, string $from, string $to): Builder
    {
        [$from, $to] = SettlementSourceWindow::normalize($from, $to);
        $hasAvailability = Schema::hasColumn('order_item_commissions', 'available_at');
        $automaticTypes = implode(',', CommissionAdjustmentType::systemOnly());
        $recorded = 'commission_adjustments.created_at';
        $refundTime = Schema::hasColumn('commission_adjustments', 'fee_effective_at')
            ? "COALESCE(commission_adjustments.fee_effective_at, {$recorded})"
            : $recorded;
        $automaticEffective = $hasAvailability
            ? "CASE WHEN original_fee.available_at > {$refundTime} THEN original_fee.available_at ELSE {$refundTime} END"
            : $refundTime;
        $effective = "CASE WHEN commission_adjustments.type IN ({$automaticTypes}) THEN {$automaticEffective} ELSE {$recorded} END";

        return CommissionAdjustment::query()->leftJoin('order_item_commissions as original_fee', function ($join): void {
            $join->on('original_fee.id', '=', 'commission_adjustments.order_item_commission_id')
                ->on('original_fee.tenant_id', '=', 'commission_adjustments.tenant_id')->on('original_fee.vendor_id', '=', 'commission_adjustments.vendor_id')
                ->on('original_fee.currency_id', '=', 'commission_adjustments.currency_id')->on('original_fee.order_id', '=', 'commission_adjustments.order_id')
                ->on('original_fee.order_item_id', '=', 'commission_adjustments.order_item_id');
        })->when($tenantId !== null, fn (Builder $query) => $query->where('commission_adjustments.tenant_id', $tenantId))
            ->when($vendorId !== null, fn (Builder $query) => $query->where('commission_adjustments.vendor_id', $vendorId))
            ->when($currencyId !== null, fn (Builder $query) => $query->where('commission_adjustments.currency_id', $currencyId))
            ->whereRaw($effective.' >= ?', [$from])->whereRaw($effective.' < ?', [$to])
            ->select('commission_adjustments.*')->addSelect(['original_fee.id as original_id', 'original_fee.status as original_status', 'original_fee.settled_at as original_settled_at'])
            ->selectRaw(($hasAvailability ? 'original_fee.available_at' : 'NULL').' as original_available_at')->selectRaw($effective.' as source_effective_at');
    }
}
