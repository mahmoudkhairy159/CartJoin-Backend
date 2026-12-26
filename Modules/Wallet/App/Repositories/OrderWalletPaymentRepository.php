<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Support\Collection;
use Modules\Order\App\Models\Order;
use Modules\Wallet\App\Contracts\OrderWalletPaymentRepositoryInterface;
use Modules\Wallet\App\Models\OrderWalletPayment;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;

/**
 * OrderWalletPayment repository (T032).
 */
final class OrderWalletPaymentRepository extends TenantScopedRepository implements OrderWalletPaymentRepositoryInterface
{
    public function model(): string
    {
        return OrderWalletPayment::class;
    }

    public function findForOrder(int $tenantId, int $orderId, bool $lock = false): ?OrderWalletPayment
    {
        $query = $this->queryForTenant($tenantId)->where('order_id', $orderId);

        /** @var OrderWalletPayment|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?OrderWalletPayment
    {
        $query = $this->queryForTenant($tenantId)->where('public_id', $publicId);

        /** @var OrderWalletPayment|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function findByIdempotencyKey(int $tenantId, string $key, bool $lock = false): ?OrderWalletPayment
    {
        /** @var OrderWalletPayment|null $result */
        $result = $this->queryForTenant($tenantId)->where('idempotency_key', $key)->when($lock, fn ($query) => $query->lockForUpdate())->first();

        return $result;
    }

    public function findBySourceEventKey(int $tenantId, string $key, bool $lock = false): ?OrderWalletPayment
    {
        /** @var OrderWalletPayment|null $result */
        $result = $this->queryForTenant($tenantId)->where('source_event_key', $key)->when($lock, fn ($query) => $query->lockForUpdate())->first();

        return $result;
    }

    public function reserve(int $tenantId, array $attributes): OrderWalletPayment
    {
        $record = new OrderWalletPayment(['tenant_id' => $tenantId] + $attributes);
        if (! $record->save()) {
            throw new \RuntimeException('Wallet payment was not recorded.');
        }

        return $record;
    }

    public function updatePayment(OrderWalletPayment $record, array $changes): void
    {
        $this->updateOwned($record, $changes);
    }

    public function legacyOrderItems(Order $order): Collection
    {
        return $order->items()->where('tenant_id', $order->tenant_id)->orderBy('id')->get();
    }

    public function orderedAllocations(OrderWalletPayment $payment): Collection
    {
        return $payment->allocations()->where('tenant_id', $payment->tenant_id)->orderBy('allocation_rank')->get();
    }
}
