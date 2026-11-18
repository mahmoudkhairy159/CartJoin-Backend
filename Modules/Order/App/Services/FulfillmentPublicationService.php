<?php

declare(strict_types=1);

namespace Modules\Order\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Modules\Order\App\Contracts\FulfillmentPublicationInterface;
use Modules\Order\App\Contracts\FulfillmentPublicationRepositoryInterface;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Events\OrderDelivered;
use Modules\Order\App\Events\OrderStatusChanged;

final class FulfillmentPublicationService implements FulfillmentPublicationInterface
{
    public function __construct(private readonly TenantContextInterface $context, private readonly FulfillmentPublicationRepositoryInterface $repository) {}

    public function publish(int $tenantId, int $receiptId): void
    {
        if ($tenantId < 1 || $receiptId < 1 || $this->context->id() !== $tenantId) {
            throw new ModelNotFoundException;
        }
        $claim = $this->repository->claim($tenantId, $receiptId);
        if ($claim === null) {
            return;
        }
        $receipt = $claim['receipt'];
        $token = $claim['token'];
        try {
            if ($claim['status_pending']) {
                $from = match ($receipt->target_status) {
                    OrderStatusCode::PROCESSING => OrderStatus::CONFIRMED,
                    OrderStatusCode::SHIPPED => OrderStatus::PROCESSING,
                    default => OrderStatus::SHIPPED,
                };
                OrderStatusChanged::dispatch($claim['order'], $from, OrderStatus::from($receipt->target_status->wireName()),
                    null, null, $receipt->occurred_at, $receipt->is_test, $receipt->event_snapshot);
                if (! $this->repository->mark($tenantId, $receiptId, $token, 'status_published_at')) {
                    throw new \RuntimeException('Fulfillment publication lease changed.');
                }
            }
            if ($receipt->target_status === OrderStatusCode::DELIVERED && $claim['delivery_pending']) {
                OrderDelivered::dispatch($claim['order'], $receipt->is_test, $receipt->occurred_at, $receipt->event_snapshot);
                if (! $this->repository->mark($tenantId, $receiptId, $token, 'delivery_published_at')) {
                    throw new \RuntimeException('Fulfillment publication lease changed.');
                }
            }
            $this->repository->complete($tenantId, $receiptId, $token);
        } catch (\Throwable $error) {
            $this->repository->fail($tenantId, $receiptId, $token, $error::class);
            Log::warning('Fulfillment event publication deferred.', ['tenant_id' => $tenantId, 'receipt_id' => $receiptId, 'error_class' => $error::class]);
        }
    }
}
