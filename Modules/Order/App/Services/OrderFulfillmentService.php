<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Order\App\Contracts\FulfillmentPaymentPolicyInterface;
use Modules\Order\App\Contracts\OrderFulfillmentInterface;
use Modules\Order\App\Contracts\OrderFulfillmentRepositoryInterface;
use Modules\Order\App\Contracts\OrderRepositoryInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\DTOs\PhysicalFulfillmentData;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Jobs\PublishFulfillmentReceipt;
use Modules\Order\App\Models\OrderFulfillmentReceipt;

final class OrderFulfillmentService implements OrderFulfillmentInterface
{
    public function __construct(
        private readonly TenantContextInterface $context,
        private readonly OrderFulfillmentRepositoryInterface $repository,
        private readonly OrderServiceInterface $orders,
        private readonly OrderRepositoryInterface $orderRecords,
        private readonly FulfillmentPaymentPolicyInterface $payments,
        private readonly PhysicalHandoffReadInterface $handoffs,
    ) {}

    public function apply(PhysicalFulfillmentData $proof): ?OrderFulfillmentReceipt
    {
        if ($this->context->id() !== $proof->tenantId) {
            throw new ModelNotFoundException;
        }
        // A proof detached from its producer locks is not a transition authorization.
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Retain the producer evidence transaction while applying fulfillment.');
        }
        if ($proof->isTest) {
            return null;
        }

        return DB::transaction(function () use ($proof): ?OrderFulfillmentReceipt {
            $order = $this->repository->lockOrder($proof->tenantId, $proof->orderId);
            if (($order->vendor_id === null ? null : (int) $order->vendor_id) !== $proof->vendorId) {
                throw new ModelNotFoundException;
            }
            if ($receipt = $this->repository->receipt($order, $proof->target)) {
                return $receipt; // First qualified fact is retained; later observations never rewrite it.
            }
            $expectedFrom = match ($proof->target) {
                OrderStatusCode::PROCESSING => OrderStatus::CONFIRMED,
                OrderStatusCode::SHIPPED => OrderStatus::PROCESSING,
                default => OrderStatus::SHIPPED,
            };
            if ($order->status !== $expectedFrom || $order->settlement_review_at !== null
                || in_array($order->payment_status, [PaymentStatus::FAILED, PaymentStatus::REFUNDED], true)
                || ! $this->payments->mayRelease($order)) {
                return null;
            }
            $actual = $this->repository->items($order);
            $sealed = array_column($proof->items, null, 'id');
            $inCustody = $this->handoffs->hasForOrder($proof->tenantId, $proof->orderId, includeTest: false);
            $matches = count($actual) === count($sealed);
            foreach ($actual as $item) {
                $expected = $sealed[$item['id']] ?? null;
                if ($expected === null || $item['vendor_id'] !== $proof->vendorId
                    || $expected['vendor_id'] !== $item['vendor_id'] || $expected['quantity'] !== $item['quantity']
                    || ($inCustody ? $expected['refunded_quantity'] > $item['refunded_quantity']
                        : $expected['refunded_quantity'] !== $item['refunded_quantity'])) {
                    $matches = false;
                    break;
                }
            }
            if (! $matches) {
                throw new \DomainException('Purchased quantities or seller changed after fulfillment assessment.');
            }
            if ($proof->occurredAt !== null && ($proof->occurredAt->greaterThan(CarbonImmutable::now('UTC'))
                || $proof->occurredAt->lessThan($order->placed_at ?? $order->created_at))) {
                throw new \DomainException('Physical fulfillment time is outside the order lifetime.');
            }
            if ($proof->target !== OrderStatusCode::PROCESSING) {
                $this->orders->prepareForDispatch($proof->tenantId, $proof->orderId);
                $this->orderRecords->refreshLocked($order);
            }
            $receipt = $this->repository->recordAndTransition($order, $proof);
            DB::afterCommit(function () use ($receipt, $proof): void {
                try {
                    PublishFulfillmentReceipt::dispatch($proof->tenantId, (int) $receipt->id);
                } catch (\Throwable $error) {
                    Log::warning('Fulfillment publication enqueue deferred.', ['tenant_id' => $proof->tenantId,
                        'receipt_id' => $receipt->id, 'error_class' => $error::class]);
                }
            });

            return $receipt;
        });
    }
}
