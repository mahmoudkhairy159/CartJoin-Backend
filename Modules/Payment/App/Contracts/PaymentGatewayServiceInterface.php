<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Payment\App\Models\PaymentGateway;

/**
 * CRUD service contract for tenant payment-gateway configuration.
 *
 * Exists so PaymentGatewayController can satisfy
 * BaseController::getService(): BaseServiceInterface. Before this, the
 * controller returned PaymentGatewayRepositoryInterface directly — which is
 * not a BaseServiceInterface, so the override was incompatible and the whole
 * application failed to boot. It also broke the project's rule that a
 * controller never talks to a repository.
 *
 * The tenant-scoped members below exist for the same reason: the controller
 * previously reached into the repository for them, so moving them here is
 * what actually removes the layering violation rather than papering over it.
 */
interface PaymentGatewayServiceInterface extends BaseServiceInterface
{
    /**
     * Gateways belonging to one tenant.
     */
    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * A gateway scoped to its tenant. Throws (→ 404) on a cross-tenant id,
     * never 403 — a 403 would confirm the row exists (Constitution I).
     */
    public function findForTenant(int $id, int $tenantId): PaymentGateway;

    /**
     * Create a gateway, forcing tenant ownership from resolved context.
     */
    public function createForTenant(array $data, int $tenantId): PaymentGateway;

    /**
     * Update a gateway after re-checking tenant ownership.
     */
    public function updateForTenant(array $data, int $id, int $tenantId): PaymentGateway;

    /**
     * Delete a gateway after re-checking tenant ownership.
     */
    public function deleteForTenant(int $id, int $tenantId): bool;
}
