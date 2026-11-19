<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\MarketplaceOps\App\Contracts\OrderOperationsCommitmentRepositoryInterface;
use Modules\MarketplaceOps\App\Enums\ServiceTargetReason;
use Modules\MarketplaceOps\App\Models\OrderOperationsCommitment;
use Modules\MarketplaceOps\App\Models\OrderServiceTarget;

final class OrderOperationsCommitmentRepository extends CustomBaseRepository implements OrderOperationsCommitmentRepositoryInterface
{
    public function model(): string
    {
        return OrderOperationsCommitment::class;
    }

    public function retain(OrderServiceTarget $target, ?array $confirmation, ?object $policy, bool $hadPolicy): void
    {
        if (! Schema::hasTable('marketplace_order_operations_commitments')) {
            return;
        }
        $proven = $confirmation !== null && $confirmation['vendor_id'] === (int) $target->vendor_id;
        $reason = match (true) {
            ! $proven => ServiceTargetReason::NO_CONFIRMATION_EVIDENCE,
            $policy === null => $hadPolicy ? ServiceTargetReason::NO_ACCEPTANCE : ServiceTargetReason::NO_POLICY,
            $policy->dispatch_hours === null => ServiceTargetReason::CLOCK_DISABLED,
            default => ServiceTargetReason::MONITORED,
        };
        DB::table('marketplace_order_operations_commitments')->insertOrIgnore([
            'tenant_id' => $target->tenant_id, 'order_id' => $target->order_id, 'vendor_id' => $target->vendor_id,
            'target_id' => $target->id, 'confirmation_fact_id' => $proven ? $confirmation['fact_id'] : null,
            'policy_id' => $proven ? $policy?->policy_id : null, 'acceptance_id' => $proven ? $policy?->acceptance_id : null,
            'policy_hash' => $proven ? $policy?->policy_hash : null,
            'reason' => $reason->value,
            'confirmed_at' => $proven ? $confirmation['occurred_at'] : null,
            'due_at' => $reason === ServiceTargetReason::MONITORED ? CarbonImmutable::parse($confirmation['occurred_at'], 'UTC')->addHours((int) $policy->dispatch_hours)->toDateTimeString() : null,
            'recorded_at' => CarbonImmutable::now('UTC')->toDateTimeString(),
        ]);
    }

    public function due(?int $tenantId, ?int $vendorId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $asOf, int $afterId, int $limit): array
    {
        return $this->query($tenantId, $vendorId, $asOf)->where('id', '>', $afterId)
            ->where('due_at', '>=', $from->utc()->toDateTimeString())->where('due_at', '<', $to->utc()->toDateTimeString())
            ->where('due_at', '<', $asOf->utc()->toDateTimeString())->orderBy('id')->limit($limit + 1)->get()
            ->map(fn ($r): array => $this->row($r))->all();
    }

    public function projectedCount(?int $tenantId, ?int $vendorId, CarbonImmutable $asOf): int
    {
        return $this->query($tenantId, $vendorId, $asOf)->whereNotNull('confirmation_fact_id')->count();
    }

    public function forOrders(int $tenantId, array $orderIds, CarbonImmutable $asOf): array
    {
        return $this->query($tenantId, null, $asOf)->whereIn('order_id', $orderIds)->orderBy('id')->get()
            ->mapWithKeys(fn ($r): array => [(int) $r->order_id => $this->row($r)])->all();
    }

    private function query(?int $tenantId, ?int $vendorId, CarbonImmutable $asOf): Builder
    {
        return DB::table('marketplace_order_operations_commitments')
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->when($vendorId !== null, fn ($q) => $q->where('vendor_id', $vendorId))
            ->where('recorded_at', '<', $asOf->utc()->format('Y-m-d H:i:s'));
    }

    private function row(object $r): array
    {
        $iso = fn (?string $v): ?string => $v === null ? null : CarbonImmutable::parse($v, 'UTC')->toIso8601String();

        return ['cursor_id' => (int) $r->id, 'tenant_id' => (int) $r->tenant_id, 'order_id' => (int) $r->order_id,
            'vendor_id' => (int) $r->vendor_id, 'confirmed_at' => $iso($r->confirmed_at), 'due_at' => $iso($r->due_at),
            'recorded_at' => $iso($r->recorded_at), 'policy_id' => $r->policy_id === null ? null : (int) $r->policy_id,
            'acceptance_id' => $r->acceptance_id === null ? null : (int) $r->acceptance_id, 'policy_hash' => $r->policy_hash,
            'reason' => strtolower(ServiceTargetReason::from((int) $r->reason)->name)];
    }
}
