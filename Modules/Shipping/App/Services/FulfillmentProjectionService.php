<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Order\App\Contracts\OrderAmendmentGuardInterface;
use Modules\Order\App\Contracts\OrderFulfillmentInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\DTOs\PhysicalFulfillmentData;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Shipping\App\Contracts\FulfillmentAssessmentRepositoryInterface;
use Modules\Shipping\App\Contracts\FulfillmentEvidenceEvaluatorInterface;
use Modules\Shipping\App\Contracts\FulfillmentProjectionInterface;
use Modules\Shipping\App\Contracts\FulfillmentProjectionRepositoryInterface;
use Modules\Shipping\App\Enums\FulfillmentProjectionState;
use Modules\Shipping\App\Jobs\ProjectWholeOrderFulfillment;

final class FulfillmentProjectionService implements FulfillmentProjectionInterface
{
    public function __construct(
        private readonly TenantContextInterface $context,
        private readonly FulfillmentProjectionRepositoryInterface $requests,
        private readonly FulfillmentAssessmentRepositoryInterface $snapshots,
        private readonly FulfillmentEvidenceEvaluatorInterface $evaluator,
        private readonly OrderFulfillmentInterface $orders,
        private readonly OrderServiceInterface $orderService,
        private readonly OrderAmendmentGuardInterface $amendments,
    ) {}

    public function request(int $tenantId, int $orderId): void
    {
        $this->guardContext($tenantId, $orderId);
        DB::transaction(function () use ($tenantId, $orderId): void {
            $this->requests->lockOrder($tenantId, $orderId);
            $this->requests->request($tenantId, $orderId);
            if (FulfillmentRollout::automaticFor($tenantId)) {
                ProjectWholeOrderFulfillment::dispatch($tenantId, $orderId)->afterCommit();
            }
        }, 3);
    }

    public function project(int $tenantId, int $orderId): void
    {
        $this->guardContext($tenantId, $orderId);
        if (! FulfillmentRollout::automaticFor($tenantId)) {
            return;
        }
        try {
            DB::transaction(function () use ($tenantId, $orderId): void {
                $this->requests->lockOrder($tenantId, $orderId);
                $request = $this->requests->lockedRequest($tenantId, $orderId);
                if (! $request || $request->state === FulfillmentProjectionState::ATTENTION
                    || ($request->available_at !== null && $request->available_at->isFuture())
                    || ($request->state === FulfillmentProjectionState::COMPLETE && $request->processed_generation >= $request->requested_generation)) {
                    return;
                }
                $input = $this->snapshots->lockedInput($tenantId, $orderId);
                $generation = $request->requested_generation;
                if (in_array($input['order_status'], ['cancelled', 'refunded', 'refund_requested', 'delivered'], true)) {
                    $this->requests->save($request, ['processed_generation' => $generation,
                        'state' => FulfillmentProjectionState::COMPLETE, 'attempts' => 0, 'available_at' => null,
                        'last_error_class' => null, 'blockers' => []]);

                    return;
                }
                $assessment = $this->evaluator->assess($input['snapshot'], $input['manifest'], $input['evidence'], CarbonImmutable::now('UTC'));
                $returnedToSender = ! $assessment->isTest && in_array(true, array_column($assessment->parcels, 'returned_to_sender'), true);
                $completed = false;
                $blocked = $assessment->blockers;
                if ($assessment->isTest) {
                    $blocked[] = 'test_evidence_only';
                }
                if ($this->amendments->hasPendingQuantityReduction($tenantId, $orderId)) {
                    $blocked[] = 'pending_order_reduction';
                }
                if ($assessment->packingComplete && $blocked === []) {
                    if (! is_string($input['manifest']['sealed_at'] ?? null)) {
                        throw new \DomainException('A confirmed packing record requires its actual confirmation time.');
                    }
                    $stages = [OrderStatusCode::PROCESSING];
                    if ($assessment->allDispatched) {
                        $stages[] = OrderStatusCode::SHIPPED;
                    }
                    if ($assessment->allDelivered) {
                        $stages[] = OrderStatusCode::DELIVERED;
                    }
                    if (! $assessment->allDispatched && in_array(true, array_column($assessment->parcels, 'dispatched'), true)) {
                        $this->orderService->prepareForDispatch($tenantId, $orderId);
                    }
                    foreach ($stages as $stage) {
                        $occurredAt = match ($stage) {
                            OrderStatusCode::PROCESSING => CarbonImmutable::parse($input['manifest']['sealed_at'], 'UTC'),
                            OrderStatusCode::SHIPPED => $assessment->dispatchedAt,
                            default => $assessment->deliveredAt,
                        };
                        $receipt = $this->orders->apply(new PhysicalFulfillmentData($tenantId, $orderId,
                            $input['snapshot']['vendor_id'], $stage, $input['manifest']['id'], $input['manifest']['sealed_revision'],
                            $assessment->proofHash, $assessment->isTest, $occurredAt, $input['snapshot']['items']));
                        if ($receipt === null) {
                            $blocked[] = 'order_not_ready';
                        }
                        if ($stage === OrderStatusCode::DELIVERED && $receipt !== null) {
                            $completed = true;
                        }
                    }
                    if (! $assessment->allDelivered) {
                        $blocked[] = $returnedToSender ? 'parcel_returned_to_sender' : 'awaiting_physical_evidence';
                    }
                }
                $state = match (true) {
                    $completed => FulfillmentProjectionState::COMPLETE,
                    $assessment->isTest || $returnedToSender => FulfillmentProjectionState::ATTENTION,
                    default => FulfillmentProjectionState::BLOCKED,
                };
                $this->requests->save($request, ['processed_generation' => $generation,
                    'state' => $state,
                    'attempts' => 0, 'available_at' => $state === FulfillmentProjectionState::BLOCKED ? now()->addMinutes(5) : null,
                    'last_error_class' => null, 'blockers' => $completed ? [] : array_values(array_unique($blocked))]);
            }, 3);
        } catch (ModelNotFoundException) {
            // A deleted owner has no new physical lifecycle to project.
        } catch (\Throwable $error) {
            DB::transaction(function () use ($tenantId, $orderId, $error): void {
                $this->requests->lockOrder($tenantId, $orderId);
                $request = $this->requests->lockedRequest($tenantId, $orderId);
                if (! $request) {
                    throw $error;
                }
                $attempts = $request->attempts + 1;
                $this->requests->save($request, ['attempts' => $attempts,
                    'state' => $attempts >= 5 ? FulfillmentProjectionState::ATTENTION : FulfillmentProjectionState::RETRY,
                    'available_at' => $attempts >= 5 ? null : now()->addSeconds(min(900, 30 * (2 ** $attempts))),
                    'last_error_class' => $error::class, 'blockers' => []]);
            }, 3);
            Log::warning('Physical fulfillment projection deferred.', ['tenant_id' => $tenantId,
                'order_id' => $orderId, 'error_class' => $error::class]);
        }
    }

    private function guardContext(int $tenantId, int $orderId): void
    {
        if ($tenantId < 1 || $orderId < 1 || $this->context->id() !== $tenantId) {
            throw new ModelNotFoundException;
        }
    }
}
