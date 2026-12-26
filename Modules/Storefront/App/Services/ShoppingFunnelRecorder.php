<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Storefront\App\Contracts\ShoppingFunnelRecorderInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRepositoryInterface;
use Modules\Storefront\App\DTOs\ShoppingJourneyContext;
use Modules\Storefront\App\Enums\ShoppingFunnelStage;
use Modules\Storefront\App\Enums\ShoppingMeasurementActor;
use Modules\Storefront\App\Support\ShoppingMeasurementTransaction;

final readonly class ShoppingFunnelRecorder implements ShoppingFunnelRecorderInterface
{
    public function __construct(private ShoppingMeasurementRepositoryInterface $repo, private ShoppingMeasurementService $measurement) {}

    public function productViewed(ShoppingJourneyContext $context, int $productId, string $eventId): array
    {
        try {
            $product = $this->repo->visibleProduct($context->tenantId, $productId);
            if (! $product) {
                return ['recorded' => false, 'duplicate' => false];
            }
        } catch (\Throwable $e) {
            $context->state->disabled = true;
            ShoppingMeasurementTransaction::failed($e);

            return ['recorded' => false, 'duplicate' => false];
        }
        $result = $this->record($context, ShoppingFunnelStage::PRODUCT_VIEWED, $eventId, ['product_id' => $productId, 'vendor_ids' => [$product['vendor_id']]], false);

        return ['recorded' => isset($result['id']), 'duplicate' => (bool) ($result['duplicate'] ?? false)] + (isset($result['error']) ? ['error' => $result['error']] : []);
    }

    public function cartQuantityAdded(ShoppingJourneyContext $context, int $cartId, int $variantId, int $beforeQty, int $afterQty, ?int $frozenVendorId, string $operationKey): void
    {
        if ($cartId < 1 || $variantId < 1 || $beforeQty < 0 || $afterQty <= $beforeQty || $context->ownerUserId === null) {
            return;
        }
        $this->record($context, ShoppingFunnelStage::ITEM_ADDED, $operationKey, ['cart_id' => $cartId, 'variant_id' => $variantId, 'before_quantity' => $beforeQty, 'after_quantity' => $afterQty, 'vendor_ids' => [$frozenVendorId]], true);
    }

    public function checkoutSubmitted(ShoppingJourneyContext $context, int $cartId, string $submissionKey, array $frozenVendorIds): ?int
    {
        if ($cartId < 1 || $context->ownerUserId === null) {
            return null;
        }

        return $this->record($context, ShoppingFunnelStage::CHECKOUT_SUBMITTED, $submissionKey, ['cart_id' => $cartId, 'vendor_ids' => $frozenVendorIds], true)['id'] ?? null;
    }

    public function invoicePlaced(ShoppingJourneyContext $context, ?int $submissionReceiptId, int $invoiceId, array $childOrders): void
    {
        if ($invoiceId < 1 || $childOrders === [] || $context->ownerUserId === null) {
            return;
        }
        $children = [];
        foreach ($childOrders as $child) {
            if (! isset($child['order_id']) || (int) $child['order_id'] < 1) {
                return;
            }$children[] = ['order_id' => (int) $child['order_id'], 'vendor_id' => isset($child['vendor_id']) ? (int) $child['vendor_id'] : null];
        }
        usort($children, fn ($a, $b) => $a['order_id'] <=> $b['order_id']);
        $cartId = null;
        if ($submissionReceiptId !== null) {
            try {
                $submission = $this->repo->eventById($context->tenantId, $context->journeyId, $submissionReceiptId);
                if ($submission && (int) $submission->kind === ShoppingFunnelStage::CHECKOUT_SUBMITTED->value) {
                    $cartId = $submission->cart_id === null ? null : (int) $submission->cart_id;
                } else {
                    $submissionReceiptId = null;
                }
            } catch (\Throwable $e) {
                $context->state->disabled = true;
                ShoppingMeasurementTransaction::failed($e);

                return;
            }
        }
        $this->record($context, ShoppingFunnelStage::PURCHASE_PLACED, 'invoice:'.$invoiceId, ['cart_id' => $cartId, 'invoice_id' => $invoiceId, 'submission_receipt_id' => $submissionReceiptId, 'vendor_ids' => array_column($children, 'vendor_id'), 'child_orders' => $children], true);
    }

    public function verifiedGuestTransition(ShoppingJourneyContext $context, int $guestSessionId, int $guestUserId, int $buyerUserId, string $operation): void
    {
        if ($context->state->disabled || $buyerUserId < 1 || ! in_array($operation, ['merge', 'claim'], true)) {
            return;
        }
        try {
            DB::transaction(function () use ($context, $guestSessionId, $guestUserId, $buyerUserId): void {
                $this->repo->lockTenant($context->tenantId);
                $policy = $this->repo->policy($context->tenantId, true);
                $j = $this->repo->journey($context->tenantId, $context->journeyId, true);
                if (! $j || $this->measurement->status($j, $policy) !== 'active') {
                    return;
                }
                $target = $this->measurement->actorHash($context->tenantId, ShoppingMeasurementActor::AUTHENTICATED, $buyerUserId);
                if ($j->actor_kind === ShoppingMeasurementActor::AUTHENTICATED->value) {
                    return;
                }
                if ($context->actor !== ShoppingMeasurementActor::GUEST || $context->guestSessionId !== $guestSessionId || $context->ownerUserId !== $guestUserId) {
                    return;
                }
                if ($j->actor_kind !== ShoppingMeasurementActor::ANONYMOUS->value && ! hash_equals((string) $j->actor_hash, $this->measurement->actorHash($context->tenantId, ShoppingMeasurementActor::GUEST, $guestSessionId))) {
                    return;
                }
                $this->repo->bind($j, ShoppingMeasurementActor::AUTHENTICATED->value, $target);
            });
            ShoppingMeasurementTransaction::assertUsable();
        } catch (\Throwable $e) {
            $context->state->disabled = true;
            ShoppingMeasurementTransaction::failed($e);
        }
    }

    private function record(ShoppingJourneyContext $context, ShoppingFunnelStage $stage, string $key, array $payload, bool $ownerOperation): array
    {
        if ($context->state->disabled || strlen($key) > 200 || $key === '') {
            return [];
        }
        try {
            $result = DB::transaction(function () use ($context, $stage, $key, $payload, $ownerOperation): array {
                $this->repo->lockTenant($context->tenantId);
                $policy = $this->repo->policy($context->tenantId, true);
                $j = $this->repo->journey($context->tenantId, $context->journeyId, true);
                if (! $j || $this->measurement->status($j, $policy) !== 'active' || now()->utc()->lt($j->admitted_at)) {
                    return [];
                }
                $principal = ['kind' => $context->actor, 'hash' => $context->principalHash];
                if (! $this->measurement->compatible($j, $principal)) {
                    return [];
                }
                $vendors = [];
                foreach ($payload['vendor_ids'] ?? [] as $id) {
                    if ($id !== null && (int) $id < 1) {
                        return [];
                    }$vendors[$id === null ? 'first-party' : (string) (int) $id] = $id === null ? null : (int) $id;
                }
                $vendors = array_values($vendors);
                usort($vendors, fn ($a, $b) => ($a ?? 0) <=> ($b ?? 0));
                $payload['vendor_ids'] = $vendors;
                $payload['child_orders'] ??= [];
                $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
                $keyHash = hash('sha256', $key);
                $old = $this->repo->event($context->tenantId, $context->journeyId, $stage->value, $keyHash);
                if ($old) {
                    return hash_equals($old->payload_hash, $hash) ? ['id' => (int) $old->id, 'duplicate' => true] : ['error' => 'event_conflict'];
                }
                if ($j->next_sequence >= 200) {
                    return [];
                }
                if ($ownerOperation && $j->actor_kind === ShoppingMeasurementActor::ANONYMOUS->value) {
                    if ($context->actor === ShoppingMeasurementActor::ANONYMOUS) {
                        return [];
                    }$this->repo->bind($j, $context->actor->value, $context->principalHash);
                }
                $test = $j->is_test || (bool) config('storefront.measurement_source_is_test', false);
                if ($test && ! $j->is_test) {
                    $j->forceFill(['is_test' => 1, 'test_marked_at' => now()->utc()]);
                }
                $j->forceFill(['next_sequence' => $j->next_sequence + 1]);
                if ($j->next_sequence >= 200 && $j->event_limit_reached_at === null) {
                    $j->event_limit_reached_at = now()->utc();
                }$j->save();
                $now = now()->utc()->format('Y-m-d H:i:s.u');
                $id = $this->repo->insertEvent(['tenant_id' => $context->tenantId, 'journey_id' => $context->journeyId, 'kind' => $stage->value, 'sequence' => $j->next_sequence, 'key_hash' => $keyHash, 'payload_hash' => $hash,
                    'product_id' => $payload['product_id'] ?? null, 'variant_id' => $payload['variant_id'] ?? null, 'cart_id' => $payload['cart_id'] ?? null, 'invoice_id' => $payload['invoice_id'] ?? null, 'submission_receipt_id' => $payload['submission_receipt_id'] ?? null,
                    'before_quantity' => $payload['before_quantity'] ?? null, 'after_quantity' => $payload['after_quantity'] ?? null,
                    'vendor_ids' => json_encode($vendors, JSON_THROW_ON_ERROR), 'child_orders' => json_encode($payload['child_orders'], JSON_THROW_ON_ERROR), 'is_test' => (int) $test, 'occurred_at' => $now, 'observed_at' => $now]);

                return ['id' => $id, 'duplicate' => false];
            });
            ShoppingMeasurementTransaction::assertUsable();

            return $result;
        } catch (\Throwable $e) {
            $context->state->disabled = true;
            ShoppingMeasurementTransaction::failed($e);

            return [];
        }
    }
}
