<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\MarketplaceOps\App\Contracts\ServiceTargetRepositoryInterface;
use Modules\MarketplaceOps\App\Enums\DispatchEvidence;
use Modules\MarketplaceOps\App\Enums\OperationsActorType;
use Modules\MarketplaceOps\App\Models\OrderServiceTarget;
use Modules\Order\App\Enums\OrderStatusCode;

final class ServiceTargetRepository extends CustomBaseRepository implements ServiceTargetRepositoryInterface
{
    public function model(): string
    {
        return OrderServiceTarget::class;
    }

    public function lockOrder(int $tenantId, int $orderId): ?object
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
        $order = DB::table('orders')->where('tenant_id', $tenantId)->where('id', $orderId)->whereNotNull('vendor_id')
            ->whereExists(fn ($seller) => $seller->selectRaw('1')->from('vendors')->whereColumn('vendors.id', 'orders.vendor_id'))
            ->lockForUpdate()->first(['id', 'tenant_id', 'vendor_id', 'user_id', 'status']);
        if ($order) {
            $order->status = OrderStatusCode::from((int) $order->status)->wireName();
        }

        return $order;
    }

    public function actorBelongsToOrder(OperationsActorType $type, int $actorId, object $order): bool
    {
        if ($actorId <= 0) {
            return false;
        }

        return match ($type) {
            OperationsActorType::PLATFORM => DB::table('admins')->where('id', $actorId)->exists(),
            OperationsActorType::TENANT => DB::table('tenant_admins')->where('id', $actorId)->where('tenant_id', $order->tenant_id)->exists(),
            OperationsActorType::VENDOR => DB::table('vendor_admins')->where('id', $actorId)->where('vendor_id', $order->vendor_id)->exists(),
            OperationsActorType::CUSTOMER => (int) $order->user_id === $actorId && DB::table('users')->where('id', $actorId)->exists(),
            default => false,
        };
    }

    public function reconciliationBatch(int $afterId, int $limit = 200): Collection
    {
        return DB::table('orders as producer')
            // A missing historical organization cannot own a new FK-backed snapshot.
            ->join('vendors as seller', 'seller.id', '=', 'producer.vendor_id')
            ->leftJoin('marketplace_order_service_targets as target', function ($join): void {
                $join->on('target.order_id', '=', 'producer.id')->on('target.tenant_id', '=', 'producer.tenant_id');
            })
            ->where('producer.id', '>', $afterId)->where('producer.status', '<>', OrderStatusCode::PENDING->value)
            ->where(function ($candidate): void {
                $candidate->whereNull('target.id')
                    ->orWhere(function ($dispatch): void {
                        $dispatch->whereNull('target.dispatched_at')->where('target.dispatch_evidence', DispatchEvidence::AWAITING->value)->whereExists(function ($history): void {
                            $history->selectRaw('1')->from('order_status_history as evidence')
                                ->whereColumn('evidence.tenant_id', 'producer.tenant_id')->whereColumn('evidence.order_id', 'producer.id')->whereIn('evidence.to_status', ['shipped', 'delivered']);
                        });
                    })->orWhere(function ($exact): void {
                        $exact->whereNull('target.dispatched_at')->whereExists(function ($receipt): void {
                            $receipt->selectRaw('1')->from('order_fulfillment_receipts as physical')
                                ->whereColumn('physical.tenant_id', 'producer.tenant_id')->whereColumn('physical.order_id', 'producer.id')
                                ->where('physical.target_status', OrderStatusCode::SHIPPED->value)->where('physical.is_test', 0)
                                ->where(function ($timing): void {
                                    $timing->whereNotNull('physical.occurred_at')->orWhereExists(function ($later): void {
                                        $later->selectRaw('1')->from('shipment_fulfillment_evidence as exact')
                                            ->whereColumn('exact.tenant_id', 'producer.tenant_id')->whereColumn('exact.order_id', 'producer.id')
                                            ->where('exact.status', 4)->where('exact.is_test', 0);
                                    });
                                });
                        });
                    })->orWhere(function ($cancel): void {
                        $cancel->whereNull('target.cancelled_at')->whereExists(function ($history): void {
                            $history->selectRaw('1')->from('order_status_history as evidence')
                                ->whereColumn('evidence.tenant_id', 'producer.tenant_id')->whereColumn('evidence.order_id', 'producer.id')->where('evidence.to_status', 'cancelled');
                        });
                    })->orWhere(function ($unknown): void {
                        $unknown->where('target.dispatch_evidence', DispatchEvidence::AWAITING->value)
                            ->whereIn('producer.status', [OrderStatusCode::SHIPPED->value, OrderStatusCode::DELIVERED->value, OrderStatusCode::REFUND_REQUESTED->value, OrderStatusCode::REFUNDED->value]);
                    });
            })->orderBy('producer.id')->limit(min(200, max(1, $limit)))->get(['producer.id', 'producer.tenant_id']);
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

    /** Only exact, live SHIPPED receipt time can establish a whole-order dispatch clock. */
    public function physicalDispatch(int $tenantId, int $orderId): ?object
    {
        return DB::table('order_fulfillment_receipts')->where('tenant_id', $tenantId)->where('order_id', $orderId)
            ->where('target_status', OrderStatusCode::SHIPPED->value)->first(['occurred_at', 'is_test']);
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
