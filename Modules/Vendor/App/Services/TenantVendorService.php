<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use App\Support\ApiPagination;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;
use Modules\Subscription\App\Contracts\BillingNoticeServiceInterface;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Subscription\App\Exceptions\SubscriptionRuleViolation;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;
use Modules\Tenant\App\Enums\CommerceMode;
use Modules\Vendor\App\Contracts\MerchantWorkspaceLifecycleRepositoryInterface;
use Modules\Vendor\App\Contracts\TenantVendorRepositoryInterface;
use Modules\Vendor\App\Contracts\TenantVendorServiceInterface;
use Modules\Vendor\App\Contracts\VendorRepositoryInterface;
use Modules\Vendor\App\Enums\TenantVendorActorType;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Events\TenantVendorStatusChanged;
use Modules\Vendor\App\Exceptions\InvalidTenantVendorTransitionException;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\VendorAdmin\App\Services\VendorAdminPrivilegePolicy;

class TenantVendorService extends BaseService implements TenantVendorServiceInterface
{
    public function __construct(private readonly VendorRepositoryInterface $vendors,
        protected TenantVendorRepositoryInterface $tenantVendorRepository,
        protected PlatformSettingServiceInterface $settings,
    ) {}

    protected function getRepository(): TenantVendorRepositoryInterface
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
                $this->tenantVendorRepository->lockTenant((int) $data['tenant_id']);
                $vendor = $this->vendors->lockById((int) $data['vendor_id']);
                if (in_array($data['status'], [TenantVendorStatus::APPROVED, TenantVendorStatus::APPROVED->value, (string) TenantVendorStatus::APPROVED->value], true)) {
                    if (! $vendor->is_active) {
                        throw new InvalidTenantVendorTransitionException(__('vendor::app.admin.tenant_vendors.vendor-inactive'));
                    }
                    $this->assertUsableOwner((int) $vendor->id);
                    $this->checkApprovalCapacity((int) $data['tenant_id']);
                }

                $association = $this->tenantVendorRepository->createOne($data);

                if (! $association) {
                    throw new Exception(__('basemodule::app.create-failed'));
                }
                if ($association->status === TenantVendorStatus::APPROVED) {
                    $this->queueQuotaWarnings((int) $association->tenant_id);
                }
                app(MerchantWorkspaceLifecycleRepositoryInterface::class)->joined($association, true);

                return $association;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                throw new InvalidTenantVendorTransitionException(__('vendor::app.admin.tenant_vendors.duplicate-association'));
            }

            throw $e;
        }
    }

    /**
     * Transition a tenant-vendor association to a new status through the state
     * machine. Records the approver, actor type, and timestamp, appends an
     * immutable transition-history row, and persists `notes` when supplied.
     *
     * DATA-001: the read-validate-write is made atomic by locking the row
     * (`SELECT ... FOR UPDATE`) for the duration of the transaction. A
     * concurrent transition on the same association blocks until this
     * transaction commits or rolls back, then re-validates against the
     * now-current committed status — so only one of two racing requests
     * (e.g. concurrent approve/reject from pending) can ever succeed; the
     * loser deterministically observes an illegal-transition conflict
     * against the already-committed new state.
     *
     * DATA-003: `approved_by_id`/`approved_at` remain the *latest* transition
     * actor (as before), but `first_approved_by_id`/`first_approved_by_type`/
     * `first_approved_at` are written once — on the first pending→approved
     * transition — and never touched again, so original approval provenance
     * survives a later suspend/reactivate. `approved_by_type` disambiguates
     * platform-admin vs tenant-admin actors that may share a numeric ID.
     *
     * @param  int|null  $actorId  Explicit actor; falls back to the authenticated user
     *                             on the active guard via Auth::id().
     * @param  TenantVendorActorType|null  $actorType  Explicit actor type; falls back to
     *                                                 resolving the active guard set by the calling controller.
     *
     * @throws ModelNotFoundException when the association is not found
     * @throws InvalidTenantVendorTransitionException when the edge is illegal
     *                                                or a concurrent writer already committed a
     *                                                different transition first.
     */
    protected function transition(
        int $id,
        TenantVendorStatus $status,
        ?int $actorId = null,
        ?TenantVendorActorType $actorType = null
    ): TenantVendor {
        $actorId = $actorId ?? Auth::id();
        $actorType = $actorType ?? $this->resolveActorType();
        $notesInput = request()->filled('notes') ? request()->input('notes') : null;

        [$association, $previousStatus] = DB::transaction(function () use ($id, $status, $actorId, $actorType, $notesInput) {
            $association = $this->tenantVendorRepository->getOneById($id);
            if (! $association) {
                throw (new ModelNotFoundException)->setModel(TenantVendor::class, [$id]);
            }

            // Checkout and link changes serialize on the same store row.
            $tenantId = (int) $association->tenant_id;
            $this->tenantVendorRepository->lockTenant($tenantId);
            if ($status === TenantVendorStatus::APPROVED) {
                if (! $this->vendors->lockById((int) $association->vendor_id)->is_active) {
                    throw new InvalidTenantVendorTransitionException(__('vendor::app.admin.tenant_vendors.vendor-inactive'));
                }
                $this->checkApprovalCapacity($tenantId);
            }

            $association = $this->tenantVendorRepository->lockForUpdateById($id);

            if (! $association) {
                throw (new ModelNotFoundException)->setModel(TenantVendor::class, [$id]);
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
            if ($status === TenantVendorStatus::APPROVED) {
                $this->assertUsableOwner((int) $association->vendor_id);
            }

            $notes = $notesInput ?? $association->notes;

            $attributes = [
                'status' => $status,
                'approved_by_id' => $actorId,
                'approved_by_type' => $actorType,
                'approved_at' => in_array($status, [TenantVendorStatus::APPROVED, TenantVendorStatus::SUSPENDED], true) ? now() : null,
                'notes' => $notes,
            ];

            if ($status === TenantVendorStatus::APPROVED && $association->first_approved_at === null) {
                $attributes['first_approved_by_id'] = $actorId;
                $attributes['first_approved_by_type'] = $actorType;
                $attributes['first_approved_at'] = now();
            }

            $this->tenantVendorRepository->updateAssociation($association, $attributes);
            $association = $association->fresh();

            $transition = $this->tenantVendorRepository->recordTransition(
                $association,
                $current,
                $status,
                $actorType,
                $actorId,
                $notes
            );
            app(MerchantWorkspaceLifecycleRepositoryInterface::class)
                ->statusChanged($association, 'transition:'.$transition->id);
            if ($status === TenantVendorStatus::APPROVED) {
                $this->queueQuotaWarnings((int) $association->tenant_id);
            }

            return [$association, $current];
        }, 3);

        // Dispatched only after the transaction commits, so downstream
        // listeners (e.g. Storefront cache flush) never observe an event for
        // a transition that could still be rolled back.
        event(new TenantVendorStatusChanged(
            (int) $association->id,
            (int) $association->tenant_id,
            (int) $association->vendor_id,
            $status,
            $previousStatus,
        ));

        return $association;
    }

    private function assertUsableOwner(int $vendorId): void
    {
        if (! app(VendorAdminPrivilegePolicy::class)->hasUsableOwner($vendorId)) {
            throw new InvalidTenantVendorTransitionException(__('vendor::app.admin.tenant_vendors.owner-required'));
        }
    }

    /**
     * Resolve the acting admin's actor type from the guard the calling
     * controller set as default (`Auth::setDefaultDriver()` in the Admin vs
     * Tenant `TenantVendorController` constructors) — platform admins and
     * tenant admins can share numeric IDs, so the guard is the only reliable
     * disambiguator available at this layer.
     */
    private function checkApprovalCapacity(int $tenantId): void
    {
        if (app(CommercePolicyInterface::class)->lockMode($tenantId) === CommerceMode::STORE) {
            throw new SubscriptionRuleViolation('marketplace_required', 'status', __('tenant::app.commerce.marketplace-required'));
        }
        if (app()->bound(EntitlementServiceInterface::class)) {
            app(EntitlementServiceInterface::class)->assertCapacity($tenantId, 'vendors');
        }
        $limit = (int) $this->settings->get('max_vendors_per_tenant');
        if ($limit > 0 && $this->tenantVendorRepository->lockAndCountApproved($tenantId, $limit) >= $limit) {
            throw new SubscriptionRuleViolation('platform_capacity_exceeded', 'status',
                __('vendor::app.admin.tenant_vendors.active-limit-reached', ['limit' => $limit])
            );
        }
    }

    private function queueQuotaWarnings(int $tenantId): void
    {
        if (app()->bound(BillingNoticeServiceInterface::class)) {
            app(BillingNoticeServiceInterface::class)->queueQuotaWarnings($tenantId, 'vendors');
        }
    }

    protected function resolveActorType(): TenantVendorActorType
    {
        return match (Auth::getDefaultDriver()) {
            'tenant-api' => TenantVendorActorType::TENANT_ADMIN,
            default => TenantVendorActorType::PLATFORM_ADMIN,
        };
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
     * @throws ModelNotFoundException when the association is not found
     */
    public function updateCommission(int $id, string $commissionPercentage)
    {
        return DB::transaction(function () use ($id, $commissionPercentage) {
            $association = $this->tenantVendorRepository->lockForUpdateById($id);

            if (! $association) {
                throw (new ModelNotFoundException)->setModel(TenantVendor::class, [$id]);
            }

            $previous = (string) $association->commission_percentage;
            if ($previous === '' || bccomp($previous, $commissionPercentage, 2) !== 0) {
                $this->tenantVendorRepository->updateAssociation($association, ['commission_percentage' => $commissionPercentage]);
                app(AuditLogServiceInterface::class)->recordTransactional((int) $association->tenant_id, 'tenant_vendor.commission_changed', $association, [
                    'from' => $previous === '' ? null : $previous,
                    'to' => bcadd($commissionPercentage, '0', 2),
                ], Auth::user());
            }

            return $association->fresh();
        });
    }

    public function findOneByTenantId(int $tenantId, int $id, array $with = [])
    {
        $association = $this->tenantVendorRepository->findOneByTenantId($tenantId, $id, $with);

        if (! $association) {
            throw (new ModelNotFoundException)->setModel(TenantVendor::class, [$id]);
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

        return $builder->paginate(ApiPagination::limit($size));
    }

    /**
     * List the `approved` tenant-vendor associations for a single vendor —
     * backs the vendor-portal tenant-workspace discovery endpoint.
     */
    public function listApprovedByVendorId(int $vendorId, int $perPage): LengthAwarePaginator
    {
        return $this->tenantVendorRepository->listApprovedByVendorId($vendorId, $perPage);
    }

    public function findApprovedWorkspace(int $vendorId, int $tenantId): ?TenantVendor
    {
        return $this->tenantVendorRepository->findApprovedWorkspace($vendorId, $tenantId);
    }
}
