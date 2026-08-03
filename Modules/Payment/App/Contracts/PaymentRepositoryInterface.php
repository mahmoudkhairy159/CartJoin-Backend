<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Payment\App\Models\Payment;

/**
 * Repository contract for Payment.
 */
interface PaymentRepositoryInterface
{
    /**
     * List payments scoped to a tenant.
     */
    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Find a payment by ID, scoped to a tenant (404 on cross-tenant).
     */
    public function findById(int $id, int $tenantId): Payment;

    /**
     * Find a payment by ID (no tenant scope — for admin cross-tenant reads).
     */
    public function findByIdGlobal(int $id): Payment;

    /**
     * List payments across all tenants (platform-admin surface only).
     */
    public function listGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Create a payment.
     */
    public function create(array $data): Payment;

    /**
     * Update a payment.
     */
    public function update(array $data, int $id): Payment;

    /**
     * Find a payment by ID, ensuring it belongs to a specific user (via order).
     */
    public function findByIdForUser(int $id, int $userId): Payment;

    /**
     * Find by provider + provider transaction ID (for webhook resolution).
     */
    public function findByProviderTransactionId(string $provider, string $providerTransactionId): ?Payment;

    /**
     * List payments belonging to one customer within a tenant.
     */
    public function listForUser(int $tenantId, int $userId, array $filters = [], int $perPage = 15): LengthAwarePaginator;
}
