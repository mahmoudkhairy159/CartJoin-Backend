<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Order\App\Contracts\OrderAmendmentGuardInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Contracts\CarrierBookingEvidenceInterface;
use Modules\Shipping\App\Contracts\CarrierBookingProvenanceInterface;
use Modules\Shipping\App\Contracts\CarrierLiveBookingReadInterface;
use Modules\Shipping\App\Contracts\FulfillmentAssessmentRepositoryInterface;
use Modules\Shipping\App\Contracts\FulfillmentAssessmentServiceInterface;
use Modules\Shipping\App\Contracts\FulfillmentEvidenceEvaluatorInterface;
use Modules\Shipping\App\Contracts\FulfillmentProjectionInterface;
use Modules\Shipping\App\Contracts\PackingManifestRepositoryInterface;
use Modules\Shipping\App\Contracts\PackingManifestServiceInterface;
use Modules\Shipping\App\Contracts\ShipmentEventRepositoryInterface;
use Modules\Shipping\App\Contracts\ShipmentEvidenceRepositoryInterface;
use Modules\Shipping\App\DTOs\FulfillmentContext;
use Modules\Shipping\App\Enums\FulfillmentActorType;
use Modules\Shipping\App\Enums\PackingManifestAction;
use Modules\Shipping\App\Enums\PackingManifestState;
use Modules\Shipping\App\Enums\ShipmentDeliveryExceptionState;
use Modules\Shipping\App\Enums\ShipmentEvidenceSource;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Exceptions\PackingManifestConflict;
use Modules\Shipping\App\Models\ShipmentFulfillmentEvent;

final class PackingManifestService implements PackingManifestServiceInterface
{
    public function __construct(private readonly PackingManifestRepositoryInterface $repository, private readonly Container $container) {}

    public function state(int $orderId): array
    {
        $context = FulfillmentContext::authenticated();
        $actor = $this->reader($context);

        return $this->describe($context, $actor, $this->repository->order($context, $orderId));
    }

    public function events(int $orderId, ?int $beforeId = null): array
    {
        $context = FulfillmentContext::authenticated();
        $this->reader($context);
        $order = $this->repository->order($context, $orderId);
        $events = $this->repository->events($order, $beforeId);

        return ['items' => $events->map(fn ($event) => $this->event($event))->all(),
            'next_before_id' => $events->count() === 100 ? (int) $events->last()->id : null];
    }

    public function save(int $orderId, array $command): array
    {
        return $this->command($orderId, PackingManifestAction::SAVED, $command);
    }

    public function seal(int $orderId, array $command): array
    {
        return $this->command($orderId, PackingManifestAction::SEALED, $command);
    }

    public function reopen(int $orderId, array $command): array
    {
        return $this->command($orderId, PackingManifestAction::REOPENED, $command);
    }

    public function voidParcel(int $orderId, array $command): array
    {
        return $this->command($orderId, PackingManifestAction::PARCEL_VOIDED, $command);
    }

    public function retryProjection(int $orderId, array $command): array
    {
        $context = FulfillmentContext::authenticated();
        $actor = $this->reader($context);
        if ($context->type !== FulfillmentActorType::TENANT || ! $actor->hasPermission('shipments.retry-fulfillment')) {
            throw new AuthorizationException;
        }
        $data = $this->validated(PackingManifestAction::SEALED, $command);
        $hash = $this->fingerprint(['action' => 'retry-fulfillment',
            'actor_id' => $context->actorId, 'tenant_id' => $context->tenantId, 'command' => $data]);

        return DB::transaction(function () use ($context, $orderId, $data, $hash): array {
            $this->repository->lockTenant($context->tenantId);
            $order = $this->repository->order($context, $orderId, true);
            $actor = $this->reader($context);
            if (! $actor->hasPermission('shipments.retry-fulfillment')) {
                throw new AuthorizationException;
            }
            $manifest = $this->repository->manifest($order, true);
            if ($manifest && ($receipt = $this->repository->retryByRequest($order, $data['idempotency_key']))) {
                if (! hash_equals($receipt->payload_hash, $hash)) {
                    throw new PackingManifestConflict(__('shipping::app.fulfillment.errors.replay'));
                }

                return [...$this->describe($context, $actor, $order), 'retry_receipt_id' => (int) $receipt->id, 'replayed' => true];
            }
            $parcels = $this->repository->parcels($order, true);
            $items = $this->repository->items($order, true);
            $snapshot = $this->snapshot($order, $items, $parcels, $this->repository->allocations($order));
            if ((int) ($manifest?->revision ?? 1) !== $data['expected_revision'] || ! hash_equals($this->fingerprint($snapshot), $data['content_fingerprint'])) {
                throw new PackingManifestConflict(__('shipping::app.fulfillment.errors.changed'));
            }
            if ($manifest?->status !== PackingManifestState::SEALED || ! $this->eligibleOrder($context, $order)) {
                $this->invalid('order', 'order_state');
            }
            $receipt = $this->repository->recordRetry($order, ['actor_id' => $context->actorId,
                'idempotency_key' => $data['idempotency_key'], 'payload_hash' => $hash,
                'reason' => $data['message'], 'previous_projection' => $this->repository->projection($order), 'recorded_at' => now()]);
            $this->container->make(FulfillmentProjectionInterface::class)->request($context->tenantId, $orderId);

            return [...$this->describe($context, $actor, $order), 'retry_receipt_id' => (int) $receipt->id, 'replayed' => false];
        }, 3);
    }

    /** Store accountability is a separate permission; a vendor claim cannot call this path. */
    public function confirmPhysical(int $orderId, array $command): array
    {
        $context = FulfillmentContext::authenticated();
        $actor = $this->reader($context);
        if ($context->type !== FulfillmentActorType::TENANT || ! $actor->hasPermission('shipments.confirm-physical')) {
            throw new AuthorizationException;
        }
        $command['message'] = is_string($command['message'] ?? null) ? trim($command['message']) : ($command['message'] ?? null);
        $rules = ['idempotency_key' => 'required|uuid', 'expected_revision' => 'required|integer|min:1',
            'content_fingerprint' => 'required|string|regex:/^[a-f0-9]{64}$/D', 'message' => 'required|string|min:10|max:4000',
            'shipment_id' => 'required|integer|min:1', 'physical_status' => 'required|integer|in:4,6,7',
            'occurred_at' => 'required|date_format:Y-m-d\\TH:i:sP', 'is_test' => 'required|boolean'];
        if (array_diff(array_keys($command), array_keys($rules)) !== []) {
            $this->invalid('command', 'scope');
        }
        $data = Validator::make($command, $rules)->validate();
        foreach (['expected_revision', 'shipment_id', 'physical_status'] as $field) {
            $data[$field] = (int) $data[$field];
        }
        $data['is_test'] = (bool) $data['is_test'];
        $time = CarbonImmutable::parse($data['occurred_at'])->utc();
        $data['occurred_at'] = $time->toDateTimeString();
        $hash = $this->fingerprint(['actor_id' => $context->actorId, 'tenant_id' => $context->tenantId, 'order_id' => $orderId, 'command' => $data]);

        return DB::transaction(function () use ($context, $orderId, $data, $hash, $time): array {
            $this->repository->lockTenant($context->tenantId);
            $order = $this->repository->order($context, $orderId, true);
            $actor = $this->reader($context);
            if (! $actor->hasPermission('shipments.confirm-physical')) {
                throw new AuthorizationException;
            }
            $manifest = $this->repository->manifest($order, true);
            $evidence = $this->container->make(ShipmentEvidenceRepositoryInterface::class);
            $source = ShipmentEvidenceSource::STORE_CONFIRMATION;
            $key = hash('sha256', $orderId.':'.$data['idempotency_key']);
            if ($receipt = $evidence->findSource($context->tenantId, $source, $key)) {
                if (! hash_equals($receipt->payload_hash, $hash)) {
                    throw new PackingManifestConflict(__('shipping::app.fulfillment.errors.replay'));
                }

                return [...$this->describe($context, $actor, $order), 'confirmation_id' => (int) $receipt->id, 'replayed' => true];
            }
            $parcels = $this->repository->parcels($order, true);
            $items = $this->repository->items($order, true);
            $snapshot = $this->snapshot($order, $items, $parcels, $this->repository->allocations($order));
            if ((int) ($manifest?->revision ?? 1) !== $data['expected_revision'] || ! hash_equals($this->fingerprint($snapshot), $data['content_fingerprint'])) {
                throw new PackingManifestConflict(__('shipping::app.fulfillment.errors.changed'));
            }
            $parcel = $parcels->firstWhere('id', $data['shipment_id']);
            if (! $parcel || $parcel->voided_at !== null || $parcel->vendor_id !== $order->vendor_id) {
                throw new ModelNotFoundException;
            }
            $physical = $this->container->make(FulfillmentAssessmentServiceInterface::class);
            $current = $physical->forOrder($context->tenantId, $orderId);
            if (! $this->eligibleOrder($context, $order) || $manifest?->status !== PackingManifestState::SEALED
                || $manifest->sealed_revision !== $manifest->revision || ! $current->packingComplete) {
                $this->invalid('manifest', 'incomplete');
            }
            $orderedAt = $order->placed_at ?? $order->created_at;
            if (! $orderedAt || $time->isFuture() || $time->lessThan($orderedAt)) {
                throw ValidationException::withMessages(['occurred_at' => __('shipping::app.fulfillment.errors.physical_time')]);
            }
            $existing = $this->repository->parcelEvidence($context->tenantId, $orderId, [$parcel->id])->get($parcel->id);
            $provenance = CarrierBookingProvenanceInterface::class;
            if (! $this->container->bound($provenance)) {
                throw new \LogicException('Physical confirmation requires the booking provenance registry.');
            }
            $testBooking = $this->container->make($provenance)->hasTestBooking($context->tenantId, (int) $parcel->id);
            if (! $data['is_test'] && ((bool) ($existing?->has_test ?? false) || $testBooking)) {
                throw ValidationException::withMessages(['is_test' => __('shipping::app.fulfillment.errors.test_confirmation')]);
            }
            $status = ShipmentStatus::from($data['physical_status']);
            if ($status === ShipmentStatus::RETURNED && ($data['is_test'] || ! (bool) ($existing?->has_live_handoff ?? false))) {
                throw ValidationException::withMessages(['physical_status' => __('shipping::app.fulfillment.errors.return_requires_handoff')]);
            }
            $lifecycle = $this->container->make(ShipmentLifecycleService::class);
            $parcel->setRelation('order', $order);
            if (! $lifecycle->acceptsVerified($parcel, $status, $time, $data['is_test'])) {
                throw ValidationException::withMessages(['physical_status' => __('shipping::app.fulfillment.errors.physical_conflict')]);
            }
            $receipt = $evidence->record(['tenant_id' => $context->tenantId, 'order_id' => $orderId, 'shipment_id' => $parcel->id,
                'source' => $source, 'source_reference' => 'store:'.$context->actorId.':manifest:'.$manifest->id.':revision:'.$manifest->revision,
                'source_key' => $key, 'payload_hash' => $hash, 'status' => $data['physical_status'], 'is_test' => $data['is_test'],
                'actor_type' => FulfillmentActorType::TENANT, 'actor_id' => $context->actorId,
                'explanation' => $data['message'], 'occurred_at' => $time, 'recorded_at' => now()]);
            $assessment = $physical->forOrder($context->tenantId, $orderId);
            if ($assessment->blockers !== []) {
                throw ValidationException::withMessages(['physical_status' => __('shipping::app.fulfillment.errors.physical_conflict')]);
            }
            $this->container->make(ShipmentEventRepositoryInterface::class)->create([
                'tenant_id' => $parcel->tenant_id, 'shipment_id' => $parcel->id,
                'status' => $status, 'occurred_at' => $time, 'is_verified' => 1, 'is_test' => (int) $data['is_test']]);
            if (! $data['is_test']) {
                $lifecycle->applyVerified($parcel, $status, $time);
                if ($status === ShipmentStatus::DELIVERED) {
                    $this->container->make(ShipmentDeliveryExceptionService::class)->recordProgress($parcel, $time);
                }
                if ($status === ShipmentStatus::RETURNED) {
                    $this->container->make(ShipmentDeliveryExceptionService::class)->recordCarrier($parcel, 'store-confirmation:'.$receipt->id,
                        ShipmentDeliveryExceptionState::RETURNED_TO_SENDER, $time);
                }
            }
            $this->container->make(FulfillmentProjectionInterface::class)->request($context->tenantId, $orderId);

            return [...$this->describe($context, $actor, $order), 'confirmation_id' => (int) $receipt->id, 'replayed' => false];
        }, 3);
    }

    public function prepareParcelCreation(int $orderId, FulfillmentActorType $surface, bool $forReplay = false): Order
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Parcel creation must retain the packing locks until commit.');
        }
        $context = FulfillmentContext::authenticated();
        if ($context->type !== $surface || ! in_array($surface, [FulfillmentActorType::TENANT, FulfillmentActorType::VENDOR], true)) {
            throw new AuthorizationException;
        }
        $this->repository->lockTenant($context->tenantId);
        $order = $this->repository->order($context, $orderId, true);
        $actor = $this->repository->actor($context);
        if (! $actor->hasPermission($surface === FulfillmentActorType::VENDOR ? 'vendor.shipments.create' : 'shipments.create')) {
            throw new AuthorizationException;
        }
        if ($forReplay) {
            return $order;
        }
        if ($this->repository->manifest($order, true)?->status === PackingManifestState::SEALED) {
            $this->invalid('manifest', 'sealed');
        }
        if (! $this->eligibleOrder($context, $order) || ! in_array($order->status, [OrderStatus::CONFIRMED, OrderStatus::PROCESSING], true)) {
            $this->invalid('order_id', 'order_state');
        }

        return $order;
    }

    private function command(int $orderId, PackingManifestAction $action, array $command): array
    {
        $context = FulfillmentContext::authenticated();
        $actor = $this->reader($context);
        if (! $this->canWrite($context, $actor)) {
            throw new AuthorizationException;
        }
        $data = $this->validated($action, $command);
        $order = $this->repository->order($context, $orderId);
        $hash = $this->fingerprint(['action' => $action->value, 'actor_type' => $context->type->value,
            'actor_id' => $context->actorId, 'tenant_id' => $order->tenant_id, 'command' => $data]);

        return DB::transaction(function () use ($context, $orderId, $order, $action, $data, $hash): array {
            // Carrier operations already serialize at the store. Keep the same
            // store -> order -> manifest -> sorted parcel/item lock order.
            $this->repository->lockTenant((int) $order->tenant_id);
            $order = $this->repository->order($context, $orderId, true);
            $actor = $this->reader($context);
            if (! $this->canWrite($context, $actor)) {
                throw new AuthorizationException;
            }
            $manifest = $this->repository->manifest($order, true);
            if ($manifest && ($receipt = $this->repository->eventByRequest($manifest, $data['idempotency_key']))) {
                if (! hash_equals($receipt->payload_hash, $hash)) {
                    throw new PackingManifestConflict(__('shipping::app.fulfillment.errors.replay'));
                }

                return [...$this->describe($context, $actor, $order), 'receipt' => $this->event($receipt), 'replayed' => true];
            }
            $parcels = $this->repository->parcels($order, true);
            $items = $this->repository->items($order, true);
            $snapshot = $this->snapshot($order, $items, $parcels, $this->repository->allocations($order));
            if ((int) ($manifest?->revision ?? 1) !== (int) $data['expected_revision']
                || ! hash_equals($this->fingerprint($snapshot), $data['content_fingerprint'])) {
                throw new PackingManifestConflict(__('shipping::app.fulfillment.errors.changed'));
            }
            if (! $this->eligibleOrder($context, $order)) {
                $this->invalid('order', 'order_state');
            }
            $sealed = $manifest?->status === PackingManifestState::SEALED;
            if ($action === PackingManifestAction::REOPENED) {
                if (! $sealed || $this->hasHandoff($parcels) || $this->hasLiveBooking($parcels)) {
                    $this->invalid('manifest', 'reopen');
                }
            } elseif ($sealed) {
                $this->invalid('manifest', 'sealed');
            }
            $manifest ??= $this->repository->createManifest($order);
            if ($action === PackingManifestAction::SAVED) {
                // Legacy handoff needs a store operator's deliberate adoption;
                // vendor claims must not rewrite an already moving parcel set.
                if ($context->type === FulfillmentActorType::VENDOR && $this->hasHandoff($parcels)) {
                    $this->invalid('manifest', 'legacy_review');
                }
                $this->validateAllocations($order, $items, $parcels, $data['allocations']);
                $this->repository->replaceAllocations($manifest, $data['allocations']);
            }
            if ($action === PackingManifestAction::SEALED) {
                $this->validateAllocations($order, $items, $parcels, $snapshot['allocations']);
                if ($context->type === FulfillmentActorType::VENDOR && $this->hasHandoff($parcels)) {
                    $this->invalid('manifest', 'legacy_review');
                }
                if ($this->readiness($order, $items, $parcels, $snapshot['allocations']) !== []) {
                    $this->invalid('allocations', 'incomplete');
                }
            }
            if ($action === PackingManifestAction::PARCEL_VOIDED) {
                $parcel = $parcels->firstWhere('id', (int) $data['shipment_id']);
                if (! $parcel || $parcel->vendor_id !== $order->vendor_id) {
                    throw new ModelNotFoundException;
                }
                if ($parcel->voided_at !== null || $this->hasHandoff(collect([$parcel]))) {
                    $this->invalid('shipment_id', 'void');
                }
                if (! $this->container->bound(CarrierBookingEvidenceInterface::class)
                    || $this->container->make(CarrierBookingEvidenceInterface::class)->hasBooking((int) $order->tenant_id, (int) $parcel->id)) {
                    $this->invalid('shipment_id', 'booking');
                }
                $this->repository->voidParcel($parcel, $data['message']);
            }
            $revision = $manifest->revision + 1;
            $changes = ['revision' => $revision];
            if ($action === PackingManifestAction::SEALED) {
                $changes += ['status' => PackingManifestState::SEALED, 'sealed_revision' => $revision,
                    'sealed_fingerprint' => $this->fingerprint($snapshot), 'sealed_snapshot' => $snapshot,
                    'sealed_at' => now(), 'sealed_by_type' => $context->type, 'sealed_by_id' => $context->actorId];
            } elseif ($action === PackingManifestAction::REOPENED) {
                $changes += ['status' => PackingManifestState::DRAFT, 'sealed_revision' => null,
                    'sealed_fingerprint' => null, 'sealed_snapshot' => null, 'sealed_at' => null,
                    'sealed_by_type' => null, 'sealed_by_id' => null];
            }
            $this->repository->saveManifest($manifest, $changes);
            $after = $this->snapshot($order, $items, $this->repository->parcels($order), $this->repository->allocations($order));
            $receipt = $this->repository->record($manifest, ['action' => $action, 'actor_type' => $context->type,
                'actor_id' => $context->actorId, 'result_revision' => $revision,
                'idempotency_key' => $data['idempotency_key'], 'payload_hash' => $hash,
                'snapshot' => $after, 'message' => $data['message'], 'occurred_at' => now()]);
            $this->container->make(FulfillmentProjectionInterface::class)
                ->request((int) $order->tenant_id, (int) $order->id);

            return [...$this->describe($context, $actor, $order), 'receipt' => $this->event($receipt), 'replayed' => false];
        }, 3);
    }

    private function validated(PackingManifestAction $action, array $command): array
    {
        if (isset($command['message']) && is_string($command['message'])) {
            $command['message'] = trim($command['message']);
        }
        $rules = ['idempotency_key' => 'required|uuid', 'expected_revision' => 'required|integer|min:1',
            'content_fingerprint' => 'required|string|regex:/^[a-f0-9]{64}$/D', 'message' => 'required|string|min:10|max:4000'];
        if ($action === PackingManifestAction::SAVED) {
            $rules += ['allocations' => 'present|array|max:2000', 'allocations.*' => 'array:shipment_id,order_item_id,quantity',
                'allocations.*.shipment_id' => 'required|integer|min:1', 'allocations.*.order_item_id' => 'required|integer|min:1',
                'allocations.*.quantity' => 'required|integer|min:1'];
        } elseif ($action === PackingManifestAction::PARCEL_VOIDED) {
            $rules['shipment_id'] = 'required|integer|min:1';
        }
        foreach (array_diff(array_keys($command), array_filter(array_keys($rules), fn ($key) => ! str_contains($key, '.'))) as $unknown) {
            throw ValidationException::withMessages([$unknown => __('shipping::app.fulfillment.errors.scope')]);
        }
        $data = Validator::make($command, $rules)->validate();
        $data['expected_revision'] = (int) $data['expected_revision'];
        if (isset($data['shipment_id'])) {
            $data['shipment_id'] = (int) $data['shipment_id'];
        }
        if (isset($data['allocations'])) {
            $data['allocations'] = array_map(fn ($row) => ['shipment_id' => (int) $row['shipment_id'],
                'order_item_id' => (int) $row['order_item_id'], 'quantity' => (int) $row['quantity']], $data['allocations']);
            usort($data['allocations'], fn ($a, $b) => [$a['shipment_id'], $a['order_item_id']] <=> [$b['shipment_id'], $b['order_item_id']]);
        }

        return $data;
    }

    private function reader(FulfillmentContext $context): Model
    {
        $actor = $this->repository->actor($context);
        if (! $actor->hasPermission($context->type === FulfillmentActorType::VENDOR ? 'vendor.shipments.show' : 'shipments.show')) {
            throw new AuthorizationException;
        }

        return $actor;
    }

    private function canWrite(FulfillmentContext $context, Model $actor): bool
    {
        return $context->type !== FulfillmentActorType::PLATFORM
            && $actor->hasPermission($context->type === FulfillmentActorType::VENDOR ? 'vendor.shipments.fulfillment' : 'shipments.fulfillment');
    }

    private function eligibleOrder(FulfillmentContext $context, Order $order): bool
    {
        if ($order->settlement_review_at !== null
            || in_array($order->payment_status, [PaymentStatus::FAILED, PaymentStatus::REFUNDED], true)
            || $this->container->make(OrderAmendmentGuardInterface::class)->hasPendingQuantityReduction(
                (int) $order->tenant_id, (int) $order->id,
            )) {
            return false;
        }

        return in_array($order->status, [OrderStatus::CONFIRMED, OrderStatus::PROCESSING], true)
            || ($context->type === FulfillmentActorType::TENANT && $order->status === OrderStatus::SHIPPED);
    }

    private function hasHandoff(Collection $parcels): bool
    {
        if ($parcels->contains(fn ($parcel) => $parcel->shipped_at !== null || $parcel->delivered_at !== null
            || in_array($parcel->status, [ShipmentStatus::DISPATCHED, ShipmentStatus::IN_TRANSIT, ShipmentStatus::DELIVERED, ShipmentStatus::RETURNED], true))) {
            return true;
        }
        $first = $parcels->first();

        return $first !== null && $this->repository->parcelEvidence((int) $first->tenant_id, (int) $first->order_id, $parcels->pluck('id')->all())
            ->contains(fn ($evidence) => (int) $evidence->has_handoff === 1);
    }

    private function validateAllocations(Order $order, Collection $items, Collection $parcels, array $rows): void
    {
        $seen = $totals = [];
        foreach ($rows as $row) {
            $item = $items->firstWhere('id', $row['order_item_id']);
            $parcel = $parcels->firstWhere('id', $row['shipment_id']);
            if (! $item || ! $parcel || $item->vendor_id !== $order->vendor_id || $parcel->vendor_id !== $order->vendor_id) {
                throw new ModelNotFoundException;
            }
            if ($parcel->voided_at !== null) {
                $this->invalid('allocations', 'void');
            }
            $key = $row['shipment_id'].':'.$row['order_item_id'];
            if (isset($seen[$key])) {
                $this->invalid('allocations', 'duplicate');
            }
            $seen[$key] = true;
            $totals[$item->id] = ($totals[$item->id] ?? 0) + $row['quantity'];
            if ($totals[$item->id] > $this->requiredQuantity($item)) {
                $this->invalid('allocations', 'quantity');
            }
        }
    }

    private function readiness(Order $order, Collection $items, Collection $parcels, array $rows): array
    {
        $active = $parcels->filter(fn ($parcel) => $parcel->voided_at === null);
        if ($items->isEmpty() || $active->isEmpty() || $items->sum(fn ($item) => $this->requiredQuantity($item)) < 1
            || $items->contains(fn ($item) => $item->quantity < 1 || $item->vendor_id !== $order->vendor_id
                || $item->refunded_qty < 0 || $item->refunded_qty > $item->quantity)
            || $active->contains(fn ($parcel) => $parcel->vendor_id !== $order->vendor_id)) {
            return [__('shipping::app.fulfillment.errors.incomplete')];
        }
        $seen = [];
        foreach ($rows as $row) {
            $key = $row['shipment_id'].':'.$row['order_item_id'];
            if ($row['quantity'] < 1 || ! $items->contains('id', $row['order_item_id'])
                || ! $active->contains('id', $row['shipment_id']) || isset($seen[$key])) {
                return [__('shipping::app.fulfillment.errors.incomplete')];
            }
            $seen[$key] = true;
        }
        foreach ($items as $item) {
            if (collect($rows)->where('order_item_id', $item->id)->sum('quantity') !== $this->requiredQuantity($item)) {
                return [__('shipping::app.fulfillment.errors.incomplete')];
            }
        }
        foreach ($active as $parcel) {
            if (collect($rows)->where('shipment_id', $parcel->id)->sum('quantity') < 1) {
                return [__('shipping::app.fulfillment.errors.incomplete')];
            }
        }

        return [];
    }

    private function snapshot(Order $order, Collection $items, Collection $parcels, Collection $allocations): array
    {
        $evidence = $this->repository->parcelEvidence((int) $order->tenant_id, (int) $order->id, $parcels->pluck('id')->all());

        return ['order_id' => (int) $order->id, 'tenant_id' => (int) $order->tenant_id, 'vendor_id' => $order->vendor_id,
            'order_status' => $order->status->value,
            'items' => $items->map(fn ($item) => ['id' => (int) $item->id, 'vendor_id' => $item->vendor_id,
                'sku' => $item->sku, 'product_name' => $item->product_name, 'quantity' => (int) $item->quantity,
                'refunded_quantity' => (int) $item->refunded_qty, 'required_quantity' => $this->requiredQuantity($item)])->all(),
            'parcels' => $parcels->map(fn ($parcel) => ['id' => (int) $parcel->id, 'vendor_id' => $parcel->vendor_id,
                'status' => $parcel->status->value, 'tracking_number' => $parcel->tracking_number,
                'shipped_at' => $parcel->getRawOriginal('shipped_at'), 'delivered_at' => $parcel->getRawOriginal('delivered_at'),
                'voided_at' => $parcel->getRawOriginal('voided_at'),
                'has_handoff_evidence' => (bool) ($evidence->get($parcel->id)?->has_handoff ?? false),
                'has_test_evidence' => (bool) ($evidence->get($parcel->id)?->has_test ?? false),
                'last_evidence_id' => isset($evidence[$parcel->id]) ? (int) $evidence[$parcel->id]->last_evidence_id : null])->all(),
            'allocations' => $allocations->map(fn ($row) => ['shipment_id' => (int) $row->shipment_id,
                'order_item_id' => (int) $row->order_item_id, 'quantity' => (int) $row->quantity])->all()];
    }

    private function describe(FulfillmentContext $context, Model $actor, Order $order): array
    {
        $manifest = $this->repository->manifest($order);
        $items = $this->repository->items($order);
        $parcels = $this->repository->parcels($order);
        $snapshot = $this->snapshot($order, $items, $parcels, $this->repository->allocations($order));
        $ready = $this->readiness($order, $items, $parcels, $snapshot['allocations']);
        $eligibleOrder = $this->eligibleOrder($context, $order);
        $write = $this->canWrite($context, $actor) && $eligibleOrder;
        $sealed = $manifest?->status === PackingManifestState::SEALED;
        $legacy = $context->type === FulfillmentActorType::VENDOR && $this->hasHandoff($parcels);
        $events = $this->repository->events($order);

        return [...$snapshot, 'order_number' => $order->order_number,
            'status' => $manifest?->status?->value ?? PackingManifestState::DRAFT->value,
            'revision' => (int) ($manifest?->revision ?? 1), 'sealed_revision' => $manifest?->sealed_revision,
            'sealed_at' => $manifest?->sealed_at?->toIso8601String(), 'content_fingerprint' => $this->fingerprint($snapshot),
            'physical_progress' => $this->progress($order),
            'retry_receipts' => $context->type === FulfillmentActorType::VENDOR ? [] : $this->repository->retryHistory($order),
            'readiness_errors' => $ready, 'complete' => $ready === [],
            'readiness_error_codes' => $ready === [] ? [] : ['incomplete'],
            'order_ready' => $eligibleOrder,
            'order_blocked_code' => $eligibleOrder ? null : 'order_state',
            'order_blocked_reason' => $eligibleOrder ? null : __('shipping::app.fulfillment.errors.order_state'),
            'can_retry_fulfillment' => $context->type === FulfillmentActorType::TENANT && $actor->hasPermission('shipments.retry-fulfillment') && $sealed && $eligibleOrder,
            'can_confirm_physical' => $context->type === FulfillmentActorType::TENANT && $actor->hasPermission('shipments.confirm-physical') && $sealed && $eligibleOrder,
            'can_save' => $write && ! $sealed && ! $legacy,
            'can_seal' => $write && ! $sealed && ! $legacy && $ready === [],
            'can_reopen' => $write && $sealed && ! $this->hasHandoff($parcels) && ! $this->hasLiveBooking($parcels),
            'can_void' => $write && ! $sealed && $this->canVoidAny($parcels),
            'can_create_parcel' => ! $sealed && $eligibleOrder
                && in_array($order->status, [OrderStatus::CONFIRMED, OrderStatus::PROCESSING], true)
                && match ($context->type) {
                    FulfillmentActorType::TENANT => $actor->hasPermission('shipments.create'),
                    FulfillmentActorType::VENDOR => $actor->hasPermission('vendor.shipments.create'),
                    default => false,
                },
            'events' => $events->reverse()->values()->map(fn ($event) => $this->event($event))->all(),
            'history_before_id' => $events->count() === 100 ? (int) $events->last()->id : null];
    }

    private function progress(Order $order): array
    {
        return DB::transaction(function () use ($order): array {
            $input = $this->container->make(FulfillmentAssessmentRepositoryInterface::class)
                ->lockedInput((int) $order->tenant_id, (int) $order->id);
            $assessment = $this->container->make(FulfillmentEvidenceEvaluatorInterface::class)
                ->assess($input['snapshot'], $input['manifest'], $input['evidence'], CarbonImmutable::now('UTC'));
            $parcels = array_map(fn ($parcel) => [
                'shipment_id' => $parcel['shipment_id'], 'quantity' => $parcel['quantity'],
                'dispatched' => $parcel['dispatched'], 'delivered' => $parcel['delivered'],
                'dispatched_at' => $parcel['dispatched_at']?->toIso8601String(),
                'delivered_at' => $parcel['delivered_at']?->toIso8601String(),
            ], $assessment->parcels);

            return ['packing_complete' => $assessment->packingComplete, 'all_dispatched' => $assessment->allDispatched,
                'all_delivered' => $assessment->allDelivered, 'is_test' => $assessment->isTest,
                'required_quantity' => array_sum(array_column($input['snapshot']['items'], 'required_quantity')),
                'dispatched_quantity' => array_sum(array_column(array_filter($parcels, fn ($p) => $p['dispatched']), 'quantity')),
                'delivered_quantity' => array_sum(array_column(array_filter($parcels, fn ($p) => $p['delivered']), 'quantity')),
                'dispatched_at' => $assessment->dispatchedAt?->toIso8601String(), 'delivered_at' => $assessment->deliveredAt?->toIso8601String(),
                'blockers' => $assessment->blockers, 'parcels' => $parcels,
                'automatic_updates_enabled' => FulfillmentRollout::automaticFor((int) $order->tenant_id),
                'projection' => $this->repository->projection($order)];
        }, 3);
    }

    private function canVoidAny(Collection $parcels): bool
    {
        if (! $this->container->bound(CarrierBookingEvidenceInterface::class)) {
            return false;
        }
        $bookings = $this->container->make(CarrierBookingEvidenceInterface::class);

        return $parcels->contains(fn ($parcel) => $parcel->voided_at === null
            && ! $this->hasHandoff(collect([$parcel]))
            && ! $bookings->hasBooking((int) $parcel->tenant_id, (int) $parcel->id));
    }

    private function hasLiveBooking(Collection $parcels): bool
    {
        return $this->container->bound(CarrierLiveBookingReadInterface::class)
            && $parcels->contains(fn ($parcel): bool => $this->container->make(CarrierLiveBookingReadInterface::class)
                ->forShipment((int) $parcel->tenant_id, (int) $parcel->id));
    }

    private function event(ShipmentFulfillmentEvent $event): array
    {
        return ['id' => (int) $event->id, 'action' => $event->action->value, 'actor_type' => $event->actor_type->value,
            'result_revision' => $event->result_revision, 'message' => $event->message,
            'snapshot' => $event->snapshot, 'occurred_at' => $event->occurred_at->toIso8601String()];
    }

    private function fingerprint(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function requiredQuantity(Model $item): int
    {
        // Refund owns the settled per-line quantity cache. A monetary refund
        // alone is not evidence that a physical unit need not be shipped.
        return max(0, (int) $item->quantity - (int) $item->refunded_qty);
    }

    private function invalid(string $field, string $key): never
    {
        throw ValidationException::withMessages([$field => __('shipping::app.fulfillment.errors.'.$key)]);
    }
}
