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

    public function paymentQueryForTenant(int $tenantId): Builder
    {
        return $this->queryForTenant($tenantId)->latest();
    }

    /**
     * Raise the payment-level restored projection by an already-validated,
     * canonical amount. Must be called inside a transaction: the row is locked
     * so the read-modify-write stays exact under concurrent per-line
     * restorations, and the arithmetic is bcmath (never float).
     *
     * The per-allocation headroom check upstream is the authority for how much
     * may be restored; this only maintains the payment-level projection that
     * reconciliation compares against.
     */
    public function incrementRestored(int $tenantId, int $paymentId, string $amount): void
    {
        $payment = $this->queryForTenant($tenantId)->whereKey($paymentId)->lockForUpdate()->first();
        if ($payment === null) {
            return;
        }

        $payment->update([
            'restored_amount' => bcadd((string) $payment->restored_amount, $amount, 2),
        ]);
    }
}
