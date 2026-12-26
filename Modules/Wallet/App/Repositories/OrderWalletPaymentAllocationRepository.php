<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Wallet\App\Contracts\OrderWalletPaymentAllocationRepositoryInterface;
use Modules\Wallet\App\Models\OrderWalletPaymentAllocation;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;

/**
 * OrderWalletPaymentAllocation repository (T032).
 */
final class OrderWalletPaymentAllocationRepository extends TenantScopedRepository implements OrderWalletPaymentAllocationRepositoryInterface
{
    public function model(): string
    {
        return OrderWalletPaymentAllocation::class;
    }

    private function forPayment(int $tenantId, int $paymentId): Builder
    {
        return $this->queryForTenant($tenantId)->where('order_wallet_payment_id', $paymentId)->orderBy('allocation_rank');
    }

    public function recordAllocation(int $tenantId, array $attributes): OrderWalletPaymentAllocation
    {
        $record = new OrderWalletPaymentAllocation(['tenant_id' => $tenantId] + $attributes);
        if (! $record->save()) {
            throw new \RuntimeException('Wallet allocation was not recorded.');
        }

        return $record;
    }

    public function updateAllocation(OrderWalletPaymentAllocation $record, array $changes): void
    {
        $this->updateOwned($record, $changes);
    }

    public function paymentLines(int $tenantId, int $paymentId, bool $lock = false): Collection
    {
        $query = $this->forPayment($tenantId, $paymentId);

        return ($lock ? $query->lockForUpdate() : $query)->get();
    }

    public function lockLine(int $tenantId, int $paymentId, int $itemId): ?OrderWalletPaymentAllocation
    {
        return $this->forPayment($tenantId, $paymentId)->where('order_item_id', $itemId)->lockForUpdate()->first();
    }
}
