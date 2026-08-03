<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\PaymentGateway;

/**
 * Repository contract for PaymentGateway.
 *
 * Note: this codebase uses concrete repositories extending CustomBaseRepository
 * without repository interfaces for most modules. This interface exists so
 * the PaymentService can be decoupled from the concrete repo for testability,
 * following the same pattern as Shipping's service interfaces.
 */
interface PaymentGatewayRepositoryInterface
{
    /**
     * List gateways scoped to a tenant.
     */
    public function list(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Find a gateway by ID, scoped to a tenant (404 on cross-tenant).
     */
    public function findById(int $id, int $tenantId): PaymentGateway;

    /**
     * Create a new gateway.
     */
    public function create(array $data): PaymentGateway;

    /**
     * Update an existing gateway.
     */
    public function update(array $data, int $id): PaymentGateway;

    /**
     * Delete a gateway.
     */
    public function delete(int $id): bool;

    /**
     * Get active gateways for a tenant.
     *
     * @return Collection<int, PaymentGateway>
     */
    public function getActive(int $tenantId): Collection;

    /**
     * Find a tenant's active gateway row for a given provider.
     *
     * Used by webhook ingestion to load the per-tenant credentials the
     * signature must be verified against.
     */
    public function findActiveByProvider(int $tenantId, PaymentGatewayProvider $provider): ?PaymentGateway;
}
