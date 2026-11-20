<?php

declare(strict_types=1);

namespace Modules\Commission\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Commission\App\Contracts\CommissionAvailabilityInterface;
use Modules\Commission\App\Contracts\CommissionAvailabilityRepositoryInterface;
use Modules\Order\App\Contracts\OrderOperationsReadInterface;
use Modules\Payment\App\Contracts\MerchantFundingReadInterface;
use Modules\Refund\App\Contracts\RefundCommissionClawbackReplayInterface;

final readonly class CommissionAvailabilityService implements CommissionAvailabilityInterface
{
    public function __construct(private CommissionAvailabilityRepositoryInterface $repository, private MerchantFundingReadInterface $funding,
        private OrderOperationsReadInterface $orders, private TenantContextInterface $context, private RefundCommissionClawbackReplayInterface $refunds) {}

    public function refreshOrder(int $tenantId, int $orderId): int
    {
        abort_unless($tenantId > 0 && $orderId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId), 404);
        if (! $this->repository->available()) {
            return 0;
        }
        $pending = $this->repository->pendingForOrder($tenantId, $orderId);
        if ($pending === []) {
            return 0;
        }
        $asOf = CarbonImmutable::now('UTC');
        $order = $this->orders->forOrders($tenantId, [$orderId], $asOf)[$orderId] ?? null;
        if ($order === null || ($order['is_test'] ?? true) || ($order['provenance_known'] ?? false) !== true
            || ($order['coverage']['owner_proven'] ?? false) !== true || ($order['coverage']['placement_proven'] ?? false) !== true
            || ! is_int($order['vendor_id'] ?? null) || $order['vendor_id'] < 1) {
            return 0;
        }
        $funding = $this->funding->forOrders($tenantId, [$orderId], $asOf)[$orderId] ?? null;
        $observed = ($funding['state'] ?? null) === 'observed' && isset($funding['occurred_at'], $funding['recorded_at']);
        $requiresReview = collect($pending)->contains(fn ($row) => (int) $row->vendor_id === $order['vendor_id']
            && $row->funding_recorded_at === null && $this->couponFundingNeedsReview($row));
        if ($requiresReview && ($funding['state'] ?? null) !== 'test') {
            $proof = $observed ? $funding : $this->funding->zeroChargeCouponProof($tenantId, $orderId, $asOf);
            if ($proof !== null) {
                $this->repository->retainCouponReviewProof($tenantId, $orderId, $order['vendor_id'],
                    CarbonImmutable::parse($proof['occurred_at'], 'UTC')->format('Y-m-d H:i:s.u'),
                    CarbonImmutable::parse($proof['recorded_at'], 'UTC')->format('Y-m-d H:i:s.u'));
            }
        }
        if (! $observed) {
            return 0;
        }

        return DB::transaction(function () use ($tenantId, $orderId, $order, $funding): int {
            $this->repository->lockTenantForPosting($tenantId);
            $pending = array_filter($this->repository->pendingForOrder($tenantId, $orderId),
                fn ($row) => (int) $row->vendor_id === $order['vendor_id'] && ! $this->couponFundingNeedsReview($row));
            $items = array_map(fn ($row): int => (int) $row->order_item_id, $pending);
            foreach (array_chunk($items, 200) as $chunk) {
                $this->refunds->replayForOrderItems($tenantId, $chunk);
            }

            return $this->repository->promote($tenantId, $orderId, $order['vendor_id'], array_column($pending, 'id'), CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u'),
                CarbonImmutable::parse($funding['occurred_at'], 'UTC')->format('Y-m-d H:i:s.u'), CarbonImmutable::parse($funding['recorded_at'], 'UTC')->format('Y-m-d H:i:s.u'));
        });
    }

    private function couponFundingNeedsReview(object $row): bool
    {
        $components = json_decode((string) ($row->base_components ?? '{}'), true, 512, JSON_THROW_ON_ERROR);

        return ($components['coupon_funding_review_required'] ?? false) === true;
    }

    public function approveSubsidy(int $tenantId, int $vendorId, int $currencyId, int $commissionId): bool
    {
        abort_unless($tenantId > 0 && ($this->context->id() === null || $this->context->id() === $tenantId), 404);

        return DB::transaction(function () use ($tenantId, $vendorId, $currencyId, $commissionId): bool {
            $this->repository->lockTenantForPosting($tenantId);
            $row = $this->repository->heldSubsidy($tenantId, $vendorId, $currencyId, $commissionId);
            if ($row === null) {
                return false;
            }
            $asOf = CarbonImmutable::now('UTC');
            $orderId = (int) $row->order_id;
            $order = $this->orders->forOrders($tenantId, [$orderId], $asOf)[$orderId] ?? null;
            if ($order === null || ($order['vendor_id'] ?? null) !== $vendorId || ($order['is_test'] ?? true)
                || ! ($order['provenance_known'] ?? false) || ! ($order['coverage']['owner_proven'] ?? false)
                || ! ($order['coverage']['placement_proven'] ?? false)) {
                return false;
            }
            $funding = $this->funding->forOrders($tenantId, [$orderId], $asOf)[$orderId] ?? null;
            $proof = match ($funding['state'] ?? null) {
                'test' => null,
                'observed' => $funding,
                default => $this->funding->zeroChargeCouponProof($tenantId, $orderId, $asOf),
            };
            $components = json_decode($row->base_components, true, flags: JSON_THROW_ON_ERROR);
            $coupon = (string) ($components['tenant_coupon_funding'] ?? '0.00');
            if (! isset($proof['occurred_at'], $proof['recorded_at'])
                || preg_match('/\A\d{1,10}(\.\d{1,2})?\z/D', $coupon) !== 1 || bccomp($coupon, '0.00', 2) <= 0
                || ! CarbonImmutable::parse($proof['occurred_at'], 'UTC')->eq(CarbonImmutable::parse($row->funding_occurred_at, 'UTC'))
                || ! CarbonImmutable::parse($proof['recorded_at'], 'UTC')->eq(CarbonImmutable::parse($row->funding_recorded_at, 'UTC'))) {
                return false;
            }
            $this->refunds->replayForOrderItems($tenantId, [(int) $row->order_item_id]);

            return $this->repository->promoteReviewedSubsidy($tenantId, $vendorId, $currencyId, $commissionId, $asOf->format('Y-m-d H:i:s.u'));
        }, 3);
    }

    public function repair(): int
    {
        if (! $this->repository->available()) {
            return 0;
        }
        $cursor = (int) Cache::get('commission.availability.repair_cursor', 0);
        $rows = $this->repository->pendingPage($cursor, 200);
        $count = 0;
        $seen = [];
        foreach ($rows as $row) {
            $cursor = (int) $row->id;
            $key = $row->tenant_id.':'.$row->order_id;
            if (isset($seen[$key])) {
                continue;
            } $seen[$key] = true;
            try {
                $count += $this->refreshOrder((int) $row->tenant_id, (int) $row->order_id);
            } catch (\Throwable $e) {
                Log::warning('Deferred commission funding availability.', ['commission_id' => $row->id, 'error_class' => $e::class]);
            }
        }
        Cache::put('commission.availability.repair_cursor', count($rows) < 200 ? 0 : $cursor, now()->addDay());

        return $count;
    }
}
