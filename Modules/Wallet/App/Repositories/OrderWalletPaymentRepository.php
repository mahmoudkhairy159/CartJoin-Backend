<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\Wallet\App\Models\OrderWalletPayment;
use Modules\Wallet\App\Repositories\Concerns\TenantScopedRepository;

/**
 * OrderWalletPayment repository (T032).
 */
final class OrderWalletPaymentRepository extends TenantScopedRepository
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

    public function findByIdempotencyKey(int $tenantId, string $key): ?OrderWalletPayment
    {
        /** @var OrderWalletPayment|null $result */
        $result = $this->queryForTenant($tenantId)->where('idempotency_key', $key)->first();

        return $result;
    }

    public function findBySourceEventKey(int $tenantId, string $key): ?OrderWalletPayment
    {
        /** @var OrderWalletPayment|null $result */
        $result = $this->queryForTenant($tenantId)->where('source_event_key', $key)->first();

        return $result;
    }

    public function paymentQueryForTenant(int $tenantId): Builder
    {
        return $this->queryForTenant($tenantId)->latest();
    }
}
