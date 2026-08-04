<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Payment\App\Contracts\PaymentGatewayServiceInterface;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Payment\App\Repositories\PaymentGatewayRepository;

/**
 * CRUD service over PaymentGatewayRepository.
 *
 * BaseService already implements the generic surface BaseController calls, so
 * this only names its repository and adds the tenant-scoped operations the
 * Tenant controller needs — which is what lets that controller stop talking
 * to the repository directly.
 */
class PaymentGatewayService extends BaseService implements PaymentGatewayServiceInterface
{
    public function __construct(
        private readonly PaymentGatewayRepository $repository,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->repository;
    }

    public function listForTenant(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->repository->list($tenantId, $filters, $perPage);
    }

    public function findForTenant(int $id, int $tenantId): PaymentGateway
    {
        return $this->repository->findById($id, $tenantId);
    }

    /**
     * tenant_id is applied from resolved context here, overwriting anything
     * the payload carried — it must never come from the request body.
     */
    public function createForTenant(array $data, int $tenantId): PaymentGateway
    {
        $data['tenant_id'] = $tenantId;

        return $this->repository->create($data);
    }

    public function updateForTenant(array $data, int $id, int $tenantId): PaymentGateway
    {
        // Ownership first: a cross-tenant id must 404 before any write.
        $this->repository->findById($id, $tenantId);

        unset($data['tenant_id']);

        return $this->repository->update($data, $id);
    }

    public function deleteForTenant(int $id, int $tenantId): bool
    {
        $this->repository->findById($id, $tenantId);

        return $this->repository->delete($id);
    }
}
