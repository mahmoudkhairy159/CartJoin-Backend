<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Vendor\App\Contracts\TenantVendorServiceInterface;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Events\TenantVendorStatusChanged;
use Modules\Vendor\App\Exceptions\InvalidTenantVendorTransitionException;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Repositories\TenantVendorRepository;

class TenantVendorService extends BaseService implements TenantVendorServiceInterface
{
    public function __construct(
        protected TenantVendorRepository $tenantVendorRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->tenantVendorRepository;
    }

    /**
     * Onboard a vendor onto a tenant (admin `store`). Defaults the association
     * to `pending` with no approver/timestamp; a subsequent `approve` action
     * sets those. Composite unique on (tenant_id, vendor_id) → 422 on duplicate.
     *
     * @throws Exception
     */
    public function createOne(array $data): Model
    {
        // Default new associations to pending. Accept either a raw int value
        // or a TenantVendorStatus case; the model cast handles either form.
        $data['status'] = $data['status'] ?? TenantVendorStatus::PENDING;
        $data['approved_by_id'] = $data['approved_by_id'] ?? null;
        $data['approved_at'] = $data['approved_at'] ?? null;

        try {
            return DB::transaction(function () use ($data) {
                $association = $this->tenantVendorRepository->createOne($data);

                if (! $association) {
                    throw new Exception(__('basemodule::app.create-failed'));
                }

                return $association;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                throw new Exception(__('vendor::app.admin.tenant_vendors.duplicate-association'));
            }

            throw $e;
        }
    }

    /**
     * Transition a tenant-vendor association to a new status through the state
     * machine. Records the approver and timestamp, and persists `notes` when supplied.
     *
     * @param  int|null  $actorId  Explicit actor; falls back to the authenticated user
     *                             on the active guard via Auth::id().
     *
     * @throws Exception when the association is not found
     * @throws InvalidTenantVendorTransitionException when the edge is illegal
     */
    protected function transition(int $id, TenantVendorStatus $status, ?int $actorId = null): TenantVendor
    {
        $association = $this->tenantVendorRepository->getOneById($id);

        if (! $association) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        // The model casts `status` to the enum, so it is already a case.
        $current = $association->status instanceof TenantVendorStatus
            ? $association->status
            : TenantVendorStatus::from((int) $association->status);

        if (! $current->canTransitionTo($status)) {
            throw new InvalidTenantVendorTransitionException(
                __('vendor::app.admin.tenant_vendors.invalid-transition')
            );
        }

        $association->update([
            'status' => $status,
            'approved_by_id' => $actorId ?? Auth::id(),
            'approved_at' => in_array($status, [TenantVendorStatus::APPROVED, TenantVendorStatus::SUSPENDED], true) ? now() : null,
            'notes' => request()->filled('notes') ? request()->input('notes') : $association->notes,
        ]);

        $association = $association->fresh();

        // Notify downstream modules (e.g. Storefront cache flush) of the
        // status change. Additive — no existing Vendor behavior changes.
        event(new TenantVendorStatusChanged(
            (int) $association->id,
            (int) $association->tenant_id,
            (int) $association->vendor_id,
            $status,
            $current,
        ));

        return $association;
    }

    public function approve(int $id, ?int $approverId = null)
    {
        return $this->transition($id, TenantVendorStatus::APPROVED, $approverId);
    }

    public function suspend(int $id)
    {
        return $this->transition($id, TenantVendorStatus::SUSPENDED);
    }

    public function reject(int $id)
    {
        return $this->transition($id, TenantVendorStatus::REJECTED);
    }

    public function markPending(int $id)
    {
        // Legal only from suspended → pending (per the documented edges).
        return $this->transition($id, TenantVendorStatus::PENDING);
    }

    /**
     * Update the commission percentage for a tenant-vendor association,
     * wrapped in a transaction so the read-modify-write is atomic.
     *
     * @throws Exception when the association is not found
     */
    public function updateCommission(int $id, float $commissionPercentage)
    {
        return DB::transaction(function () use ($id, $commissionPercentage) {
            $association = $this->tenantVendorRepository->getOneById($id);

            if (! $association) {
                throw new Exception(__('basemodule::app.not-found'));
            }

            $association->update(['commission_percentage' => $commissionPercentage]);

            return $association->fresh();
        });
    }

    public function findOneByTenantId(int $tenantId, int $id, array $with = [])
    {
        $association = $this->tenantVendorRepository->findOneByTenantId($tenantId, $id, $with);

        if (! $association) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return $association;
    }

    /**
     * List tenant-vendor associations scoped to a tenant.
     *
     * The signature exposes `with` and `perPage` as named-callable parameters
     * so the Tenant controller can call `listByTenantId($id, $filters, with: [...], perPage: $n)`.
     */
    public function listByTenantId(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        array $withCount = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        ?int $perPage = null
    ): LengthAwarePaginator {
        $builder = $this->tenantVendorRepository
            ->listByTenantId($tenantId, $filters, $with, $selected, $withCount, $sortBy, $sortDirection);

        $size = $perPage ?? (int) request()->get('per_page', config('app.pagination.per_page'));

        return $builder->paginate($size);
    }
}
