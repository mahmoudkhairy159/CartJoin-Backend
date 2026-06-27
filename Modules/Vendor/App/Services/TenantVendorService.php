<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Vendor\App\Contracts\TenantVendorServiceInterface;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Repositories\TenantVendorRepository;

class TenantVendorService extends BaseService implements TenantVendorServiceInterface
{
    public function __construct(
        protected TenantVendorRepository $tenantVendorRepository
    ) {
        $this->model = new TenantVendor;
    }

    /**
     * Transition a tenant-vendor association to a new status, recording the
     * approver (resolved from the active admin/tenant guard) and timestamp.
     *
     * @throws Exception when the association is not found
     */
    protected function transition(int $id, string $status): TenantVendor
    {
        $association = $this->tenantVendorRepository->getOneById($id);

        if (! $association) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        $association->update([
            'status' => $status,
            'approved_by_id' => Auth::id(),
            'approved_at' => in_array($status, ['approved', 'suspended'], true) ? now() : null,
        ]);

        return $association->fresh();
    }

    public function approve(int $id, ?int $approverId = null)
    {
        $association = $this->tenantVendorRepository->getOneById($id);

        if (! $association) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        $association->update([
            'status' => 'approved',
            'approved_by_id' => $approverId ?? Auth::id(),
            'approved_at' => now(),
        ]);

        return $association->fresh();
    }

    public function suspend(int $id)
    {
        return $this->transition($id, 'suspended');
    }

    public function reject(int $id)
    {
        return $this->transition($id, 'rejected');
    }

    public function markPending(int $id)
    {
        return $this->transition($id, 'pending');
    }

    public function updateCommission(int $id, float $commissionPercentage)
    {
        $association = $this->tenantVendorRepository->getOneById($id);

        if (! $association) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        $association->update(['commission_percentage' => $commissionPercentage]);

        return $association->fresh();
    }

    public function findOneByTenantId(int $tenantId, int $id, array $with = [])
    {
        $association = $this->tenantVendorRepository->findOneByTenantId($tenantId, $id, $with);

        if (! $association) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return $association;
    }

    public function listByTenantId(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        array $withCount = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc'
    ): LengthAwarePaginator {
        return $this->tenantVendorRepository
            ->listByTenantId($tenantId, $filters, $with, $selected, $withCount, $sortBy, $sortDirection)
            ->paginate((int) request()->get('per_page', config('app.pagination.per_page')));
    }
}
