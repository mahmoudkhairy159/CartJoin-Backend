<?php

declare(strict_types=1);

namespace Modules\Commission\App\Repositories;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Commission\App\Contracts\CommissionAvailabilityRepositoryInterface;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\OrderItemCommission;
use Illuminate\Database\Query\Builder;

final class CommissionAvailabilityRepository extends CustomBaseRepository implements CommissionAvailabilityRepositoryInterface
{
    public function model(): string
    {
        return OrderItemCommission::class;
    }

    public function available(): bool
    {
        return Schema::hasColumn('order_item_commissions', 'available_at') && Schema::hasColumn('order_item_commissions', 'funding_occurred_at') && Schema::hasColumn('order_item_commissions', 'funding_recorded_at');
    }

    public function lockTenantForPosting(int $tenantId): void
    {
        abort_if(DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first() === null, 404);
    }

    public function pendingForOrder(int $tenantId, int $orderId): array
    {
        return DB::table('order_item_commissions')->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->whereIn('status', [CommissionStatus::PENDING->value, CommissionStatus::REVERSED->value])->whereNull('available_at')->whereNull('settled_at')
            ->get(['id', 'vendor_id', 'order_item_id', 'base_components', 'funding_recorded_at'])->all();
    }

    public function pendingPage(int $afterId, int $limit): array
    {
        return DB::table('order_item_commissions')->whereIn('status', [CommissionStatus::PENDING->value, CommissionStatus::REVERSED->value])->whereNull('available_at')->whereNull('settled_at')
            ->where(fn ($query) => $query->whereNull('base_components->coupon_funding_review_required')->orWhereNull('funding_recorded_at'))
            ->where('id', '>', $afterId)->orderBy('id')->limit($limit)->get(['id', 'tenant_id', 'order_id'])->all();
    }

    public function promote(int $tenantId, int $orderId, int $vendorId, array $commissionIds, string $availableAt, string $fundedAt, string $recordedAt): int
    {
        return DB::table('order_item_commissions')->where('tenant_id', $tenantId)->where('order_id', $orderId)->where('vendor_id', $vendorId)
            ->whereIntegerInRaw('id', $commissionIds)
            ->whereIn('status', [CommissionStatus::PENDING->value, CommissionStatus::REVERSED->value])->whereNull('available_at')->whereNull('settled_at')
            ->whereNull('base_components->coupon_funding_review_required')
            ->where('created_at', '<=', $availableAt)
            ->update(['status' => DB::raw('CASE WHEN status = '.CommissionStatus::REVERSED->value.' THEN '.CommissionStatus::REVERSED->value.' ELSE '.CommissionStatus::AVAILABLE->value.' END'), 'available_at' => $availableAt, 'funding_occurred_at' => $fundedAt, 'funding_recorded_at' => $recordedAt]);
    }

    public function retainCouponReviewProof(int $tenantId, int $orderId, int $vendorId, string $fundedAt, string $recordedAt): void
    {
        DB::table('order_item_commissions')->where('tenant_id', $tenantId)->where('order_id', $orderId)->where('vendor_id', $vendorId)
            ->where('status', CommissionStatus::PENDING->value)->whereNull('available_at')->whereNull('settled_at')
            ->where('base_components->coupon_funding_review_required', true)->whereNull('funding_recorded_at')
            ->update(['funding_occurred_at' => $fundedAt, 'funding_recorded_at' => $recordedAt]);
    }

    public function heldSubsidy(int $tenantId, int $vendorId, int $currencyId, int $commissionId): ?object
    {
        return $this->heldSubsidyQuery($tenantId, $vendorId, $currencyId, $commissionId)->first();
    }

    public function promoteReviewedSubsidy(int $tenantId, int $vendorId, int $currencyId, int $commissionId, string $availableAt): bool
    {
        return $this->heldSubsidyQuery($tenantId, $vendorId, $currencyId, $commissionId)->update([
            'status' => DB::raw('CASE WHEN status = '.CommissionStatus::REVERSED->value.' THEN '.CommissionStatus::REVERSED->value.' ELSE '.CommissionStatus::AVAILABLE->value.' END'),
            'available_at' => $availableAt,
        ]) === 1;
    }

    private function heldSubsidyQuery(int $tenantId, int $vendorId, int $currencyId, int $commissionId): Builder
    {
        return DB::table('order_item_commissions')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)->where('id', $commissionId)
            ->whereIn('status', [CommissionStatus::PENDING->value, CommissionStatus::REVERSED->value])
            ->whereNull('available_at')->whereNull('settled_at')->where('gross_amount', '0.00')
            ->whereNotNull('funding_occurred_at')->whereNotNull('funding_recorded_at')
            ->where('base_components->coupon_funding_review_required', true);
    }
}
