<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\Wallet\App\Models\OrderWalletPaymentAllocation;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;

/**
 * OrderWalletPaymentAllocation repository (T032).
 */
final class OrderWalletPaymentAllocationRepository extends TenantScopedRepository
{
    public function model(): string
    {
        return OrderWalletPaymentAllocation::class;
    }

    public function forPayment(int $tenantId, int $paymentId): Builder
    {
        return $this->queryForTenant($tenantId)->where('order_wallet_payment_id', $paymentId)->orderBy('allocation_rank');
    }

    public function forOrderItem(int $tenantId, int $orderItemId): ?OrderWalletPaymentAllocation
    {
        /** @var OrderWalletPaymentAllocation|null $result */
        $result = $this->queryForTenant($tenantId)->where('order_item_id', $orderItemId)->first();

        return $result;
    }
}
