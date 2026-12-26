<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\MarketplaceOps\App\Contracts\ServiceTargetProjectorInterface;
use Modules\MarketplaceOps\App\Contracts\ServiceTargetRepositoryInterface;
use Modules\MarketplaceOps\App\Enums\DispatchEvidence;
use Modules\MarketplaceOps\App\Enums\OperationsActorType;
use Modules\MarketplaceOps\App\Enums\ServiceTargetReason;
use Modules\MarketplaceOps\App\Models\OrderServiceTarget;
use Modules\Shipping\App\Contracts\FulfillmentAssessmentServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;
use Modules\VendorAdmin\App\Models\VendorAdmin;

/** Read-only producer evidence; never transitions orders, approves vendors or moves money. */
final class ServiceTargetProjector implements ServiceTargetProjectorInterface
{
    public function __construct(private readonly ServiceTargetRepositoryInterface $repository) {}

    public function project(int $tenantId, int $orderId): ?OrderServiceTarget
    {
        return DB::transaction(function () use ($tenantId, $orderId): ?OrderServiceTarget {
            $order = $this->repository->lockOrder($tenantId, $orderId);
            if (! $order) {
                return null;
            }
            $target = $this->repository->target($tenantId, $orderId);
            $confirmed = $this->repository->history($tenantId, $orderId, ['confirmed']);
            if (! $target && ! $confirmed && $order->status === 'pending') {
                return null;
            }
            $attributes = [];
            if (! $target) {
                $time = $confirmed ? CarbonImmutable::parse($confirmed->created_at, 'UTC') : null;
                $policy = $time ? $this->repository->acceptedPolicy($tenantId, (int) $order->vendor_id, $time->toDateTimeString()) : null;
                $reason = match (true) {
                    $time === null => ServiceTargetReason::NO_CONFIRMATION_EVIDENCE,
                    $policy === null => $this->repository->hadPolicy($tenantId, $time->toDateTimeString()) ? ServiceTargetReason::NO_ACCEPTANCE : ServiceTargetReason::NO_POLICY,
                    $policy->dispatch_hours === null => ServiceTargetReason::CLOCK_DISABLED,
                    default => ServiceTargetReason::MONITORED,
                };
                $attributes = ['tenant_id' => $tenantId, 'vendor_id' => $order->vendor_id, 'order_id' => $orderId,
                    'confirmed_at' => $time, 'policy_id' => $policy?->policy_id, 'acceptance_id' => $policy?->acceptance_id,
                    'policy_hash' => $policy?->policy_hash, 'monitoring_reason' => $reason->value,
                    'dispatch_due_at' => $reason === ServiceTargetReason::MONITORED ? $time->addHours((int) $policy->dispatch_hours) : null];
            }
            // Recording time is not physical dispatch time. Legacy/manual history and
            // delivery-first receipts remain unknown; test receipts never score real sellers.
            $dispatch = $this->repository->physicalDispatch($tenantId, $orderId);
            $history = $this->repository->history($tenantId, $orderId, ['shipped', 'delivered']);
            $actual = $dispatch && ! $dispatch->is_test ? $dispatch->occurred_at : null;
            if ($dispatch && ! $dispatch->is_test && $actual === null) {
                // Later exact observations may refine this read model. The original
                // unknown-time Order receipt stays immutable and is never rewritten.
                $assessment = app(FulfillmentAssessmentServiceInterface::class)->forOrder($tenantId, $orderId);
                if ($assessment->allDispatched && ! $assessment->isTest) {
                    $actual = $assessment->dispatchedAt?->toDateTimeString();
                }
            }
            $attributes['dispatched_at'] = $actual;
            $attributes['dispatch_evidence'] = $actual !== null ? DispatchEvidence::RECORDED->value
                : (($dispatch || $history || in_array($order->status, ['shipped', 'delivered', 'refund_requested', 'refunded'], true))
                    ? DispatchEvidence::TIME_UNKNOWN->value : DispatchEvidence::AWAITING->value);
            if (! $target?->cancelled_at) {
                $cancel = $this->repository->history($tenantId, $orderId, ['cancelled']);
                if ($cancel) {
                    $attributes['cancelled_at'] = $cancel->created_at;
                    $actor = $this->actor($cancel->changed_by_type);
                    $verified = $this->repository->actorBelongsToOrder($actor, (int) $cancel->changed_by_id, $order);
                    $attributes['cancellation_actor_type'] = $verified ? $actor->value : OperationsActorType::UNKNOWN->value;
                    $attributes['cancellation_actor_id'] = $verified ? $cancel->changed_by_id : null;
                }
            }

            return $this->repository->saveTarget($target, $attributes);
        }, 3);
    }

    private function actor(?string $type): OperationsActorType
    {
        if ($type === null || $type === '') {
            return OperationsActorType::UNKNOWN;
        }
        $class = Relation::getMorphedModel($type) ?? $type;

        return match ($class) {
            Admin::class => OperationsActorType::PLATFORM,
            TenantAdmin::class => OperationsActorType::TENANT,
            VendorAdmin::class => OperationsActorType::VENDOR,
            User::class => OperationsActorType::CUSTOMER,
            default => OperationsActorType::UNKNOWN,
        };
    }
}
