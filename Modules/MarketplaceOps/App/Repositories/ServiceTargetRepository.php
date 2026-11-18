<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\MarketplaceOps\App\Contracts\ServiceTargetRepositoryInterface;
use Modules\MarketplaceOps\App\Models\OrderServiceTarget;

final class ServiceTargetRepository extends CustomBaseRepository implements ServiceTargetRepositoryInterface
{
    public function model(): string
    {
        return OrderServiceTarget::class;
    }

    public function lockOrder(int $tenantId, int $orderId): ?object
    {
        return DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->whereNotNull('vendor_id')->lockForUpdate()->first(['id', 'tenant_id', 'vendor_id', 'status']);
    }

    public function target(int $tenantId, int $orderId): ?OrderServiceTarget
    {
        return OrderServiceTarget::query()->where('tenant_id', $tenantId)->where('order_id', $orderId)->first();
    }

    public function history(int $tenantId, int $orderId, array $statuses): ?object
    {
        return DB::table('order_status_history')->where('tenant_id', $tenantId)->where('order_id', $orderId)->whereIn('to_status', $statuses)
            ->orderBy('created_at')->orderBy('id')->first(['created_at', 'changed_by_type', 'changed_by_id']);
    }

    public function acceptedPolicy(int $tenantId, int $vendorId, string $confirmedAt): ?object
    {
        return DB::table('marketplace_policy_acceptances as acceptance')->join('marketplace_service_policies as policy', function ($join): void {
            $join->on('policy.id', '=', 'acceptance.policy_id')->on('policy.tenant_id', '=', 'acceptance.tenant_id')->on('policy.policy_hash', '=', 'acceptance.policy_hash');
        })->where('acceptance.tenant_id', $tenantId)->where('acceptance.vendor_id', $vendorId)
            // Producer history has second precision: equal-second ordering cannot prove prior acceptance.
            ->where('acceptance.accepted_at', '<', $confirmedAt)->where('policy.published_at', '<=', $confirmedAt)
            ->orderByDesc('policy.version')->first(['acceptance.id as acceptance_id', 'policy.id as policy_id', 'policy.policy_hash', 'policy.dispatch_hours']);
    }

    public function hadPolicy(int $tenantId, string $confirmedAt): bool
    {
        return DB::table('marketplace_service_policies')->where('tenant_id', $tenantId)->where('published_at', '<=', $confirmedAt)->exists();
    }

    public function saveTarget(?OrderServiceTarget $target, array $attributes): OrderServiceTarget
    {
        $target ??= new OrderServiceTarget;
        $target->fill($attributes)->save();

        return $target;
    }
}
