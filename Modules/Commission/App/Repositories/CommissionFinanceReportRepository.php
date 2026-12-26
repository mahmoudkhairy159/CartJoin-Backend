<?php

declare(strict_types=1);

namespace Modules\Commission\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Commission\App\Contracts\CommissionFinanceReportRepositoryInterface;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Commission\App\Support\RecognizedCommission;
use Modules\Refund\App\Enums\RefundStatus;

final class CommissionFinanceReportRepository extends CustomBaseRepository implements CommissionFinanceReportRepositoryInterface
{
    public function model(): string
    {
        return OrderItemCommission::class;
    }

    public function currencyCodes(array $ids): Collection
    {
        return DB::table('currencies')->whereIn('id', $ids)->pluck('code', 'id');
    }

    /** @return array{totals: Collection, vendors: Collection, vendorNames: Collection, categories: Collection} */
    public function recognizedTotals(?int $tenantId, ?int $vendorId, string $from, string $to, bool $breakdown, string $locale): array
    {
        $effective = Schema::hasColumn('order_item_commissions', 'available_at') ? 'COALESCE(available_at, created_at)' : 'created_at';
        $originals = RecognizedCommission::query(OrderItemCommission::query())
            ->when($tenantId !== null, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->when($vendorId !== null, fn (Builder $query) => $query->where('vendor_id', $vendorId))
            ->whereRaw($effective.' >= ?', [$from])->whereRaw($effective.' < ?', [$to]);

        $totals = (clone $originals)->select('currency_id')
            ->selectRaw('SUM(gross_amount) AS gross, SUM(commission_amount) AS fee, COUNT(*) AS row_count')
            ->groupBy('currency_id')->get();

        if (! $breakdown) {
            return ['totals' => $totals, 'vendors' => collect(), 'vendorNames' => collect(), 'categories' => collect()];
        }

        $vendors = (clone $originals)->select('currency_id', 'vendor_id')
            ->selectRaw('COUNT(*) AS row_count, SUM(commission_amount) AS fee, SUM(gross_amount) AS gross')
            ->groupBy('currency_id', 'vendor_id')->orderBy('vendor_id')->get();
        $vendorNames = DB::table('vendor_translations')->where('locale', $locale)
            ->whereIn('vendor_id', $vendors->pluck('vendor_id')->unique()->all())->pluck('name', 'vendor_id');
        $categories = (clone $originals)->select('currency_id')
            ->selectRaw("CASE WHEN JSON_VALID(base_components) THEN JSON_EXTRACT(base_components, '$.category_id') END AS captured_category_id, COUNT(*) AS row_count, SUM(commission_amount) AS fee")
            ->groupBy('currency_id', 'captured_category_id')->orderBy('captured_category_id')->get();

        return compact('totals', 'vendors', 'vendorNames', 'categories');
    }

    public function pendingRefundCounts(?int $tenantId, ?int $vendorId, string $from, string $to): iterable
    {
        if (! Schema::hasColumns('refunds', ['effects_requested_at', 'effects_published_at'])) {
            return [];
        }

        // Show settled customer refunds that have not published their fee effect.
        // For missing settlement time the request clock is diagnostic only.
        $fee = 'order_item_commissions';
        $succeeded = RefundStatus::SUCCEEDED->value;
        $event = "COALESCE(refund.settled_at, (SELECT MIN(h.created_at) FROM refund_status_history h
            WHERE h.refund_id = refund.id AND h.tenant_id = refund.tenant_id AND h.to_status = {$succeeded}), refund.effects_requested_at)";
        if (Schema::hasColumn($fee, 'available_at')) {
            $event = "CASE WHEN {$fee}.available_at > {$event} THEN {$fee}.available_at ELSE {$event} END";
        }

        return RecognizedCommission::query(OrderItemCommission::query())
            ->join('refund_items as line', 'line.order_item_id', '=', "{$fee}.order_item_id")
            ->join('refunds as refund', function (JoinClause $join) use ($fee): void {
                $join->on('refund.id', '=', 'line.refund_id')->on('refund.tenant_id', '=', "{$fee}.tenant_id")
                    ->on('refund.order_id', '=', "{$fee}.order_id")->on('refund.currency_id', '=', "{$fee}.currency_id");
            })->join('order_items as original_item', function (JoinClause $join) use ($fee): void {
                $join->on('original_item.id', '=', "{$fee}.order_item_id")->on('original_item.tenant_id', '=', "{$fee}.tenant_id")
                    ->on('original_item.order_id', '=', "{$fee}.order_id")->on('original_item.vendor_id', '=', "{$fee}.vendor_id");
            })->when($tenantId !== null, fn (Builder $query) => $query->where("{$fee}.tenant_id", $tenantId))
            ->when($vendorId !== null, fn (Builder $query) => $query->where("{$fee}.vendor_id", $vendorId))
            ->where("{$fee}.commission_amount", '>', '0.00')->whereRaw('(line.amount + line.tax_amount) > 0')
            ->where('refund.status', $succeeded)
            ->whereNotNull('refund.effects_requested_at')->whereNull('refund.effects_published_at')
            ->whereRaw($event.' >= ?', [$from])->whereRaw($event.' < ?', [$to])
            ->whereNotExists(function ($query) use ($fee): void {
                $query->selectRaw('1')->from('commission_adjustments as booked')
                    ->whereColumn('booked.refund_id', 'refund.id')->whereColumn('booked.order_item_commission_id', "{$fee}.id")
                    ->whereColumn('booked.tenant_id', "{$fee}.tenant_id")->whereColumn('booked.vendor_id', "{$fee}.vendor_id")
                    ->whereColumn('booked.currency_id', "{$fee}.currency_id")->whereColumn('booked.order_id', "{$fee}.order_id")
                    ->whereColumn('booked.order_item_id', 'line.order_item_id')
                    ->whereIn('booked.type', CommissionAdjustmentType::systemOnly())->where('booked.amount', '<', '0.00');
            })->select("{$fee}.currency_id")->selectRaw('COUNT(DISTINCT refund.id) AS pending_count')->groupBy("{$fee}.currency_id")->get();
    }

    public function createdFees(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): Collection
    {
        return DB::table('order_item_commissions')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)->whereBetween('created_at', [$from, $to])->orderBy('created_at')->get();
    }

    public function createdAdjustments(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): Collection
    {
        return DB::table('commission_adjustments')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)->whereBetween('created_at', [$from, $to])->orderBy('created_at')->get();
    }
}
