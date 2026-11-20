<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use App\Support\ApiPagination;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Vendor\App\Contracts\VendorPayoutAccountServiceInterface;
use Modules\Vendor\App\Exceptions\DuplicatePayoutAccountException;
use Modules\Vendor\App\Exceptions\PayoutAccountDestinationChangedException;
use Modules\Vendor\App\Models\VendorPayoutAccount;
use Modules\Vendor\App\Repositories\VendorPayoutAccountRepository;

class VendorPayoutAccountService extends BaseService implements VendorPayoutAccountServiceInterface
{
    private const DESTINATION_FIELDS = ['vendor_id', 'tenant_id', 'provider', 'external_account_reference'];

    public function __construct(
        protected VendorPayoutAccountRepository $vendorPayoutAccountRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->vendorPayoutAccountRepository;
    }

    /**
     * Create a payout account (admin surface). Catches a unique-constraint
     * violation on (vendor_id, tenant_id) and rethrows as a domain exception so
     * the controller can respond 422 even under a race.
     *
     * @throws DuplicatePayoutAccountException|Exception
     */
    public function createOne(array $data): Model
    {
        try {
            return DB::transaction(function () use ($data) {
                $account = $this->vendorPayoutAccountRepository->createOne(Arr::only($data, self::DESTINATION_FIELDS));

                if (! $account) {
                    throw new Exception(__('basemodule::app.create-failed'));
                }

                return $account;
            }, 3);
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                throw new DuplicatePayoutAccountException(
                    __('vendor::app.admin.vendor_payout_accounts.duplicate-account')
                );
            }

            throw $e;
        }
    }

    /**
     * Create a payout account for a specific vendor + resolved tenant workspace
     * (vendor-portal surface). `vendor_id` is forced from the authenticated
     * vendor and `tenant_id` from the middleware-resolved workspace — neither
     * from the body (Principle I/IV). `is_verified` is always stripped
     * — verification is admin-only.
     *
     * @throws DuplicatePayoutAccountException|Exception
     */
    public function createForVendor(array $data, int $vendorId, int $tenantId): VendorPayoutAccount
    {
        $data['vendor_id'] = $vendorId;
        $data['tenant_id'] = $tenantId;

        return $this->createOne($data);
    }

    /**
     * Update a payout account (admin surface). Same unique-violation handling.
     *
     * @throws DuplicatePayoutAccountException|Exception
     */
    public function updateOne(array $data, int $id): bool
    {
        try {
            return DB::transaction(function () use ($data, $id): bool {
                $account = $this->vendorPayoutAccountRepository->lockById($id);

                return $this->updateLockedAccount($account, $data);
            }, 3);
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                throw new DuplicatePayoutAccountException(
                    __('vendor::app.admin.vendor_payout_accounts.duplicate-account')
                );
            }

            throw $e;
        }
    }

    /**
     * Update a payout account dual-scoped to a vendor AND the resolved tenant
     * workspace (Constitution Principle IV). `tenant_id` is immutable (moving
     * an account between tenants would break the unique pairing) and
     * `is_verified` is stripped — verification is admin-only.
     *
     * @throws Exception
     */
    public function updateForVendor(array $data, int $id, int $vendorId, int $tenantId): bool
    {
        return DB::transaction(function () use ($data, $id, $vendorId, $tenantId): bool {
            $account = $this->vendorPayoutAccountRepository->lockById($id, $tenantId, $vendorId);

            return $this->updateLockedAccount($account, Arr::only($data, ['provider', 'external_account_reference']));
        }, 3);
    }

    /**
     * Delete a payout account (admin surface).
     *
     * @throws Exception
     */
    public function deleteOne(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $this->vendorPayoutAccountRepository->lockById($id);

            $deleted = $this->vendorPayoutAccountRepository->deleteOne($id);

            if (! $deleted) {
                throw new Exception(__('basemodule::app.delete-failed'));
            }

            return true;
        }, 3);
    }

    /**
     * Delete a payout account dual-scoped to a vendor AND the resolved tenant
     * workspace (Constitution Principle IV).
     *
     * @throws Exception
     */
    public function deleteForVendor(int $id, int $vendorId, int $tenantId): bool
    {
        return DB::transaction(function () use ($id, $vendorId, $tenantId) {
            // Ensure the record belongs to the acting vendor AND the active
            // tenant workspace (404 on miss — never 403).
            $this->vendorPayoutAccountRepository->lockById($id, $tenantId, $vendorId);

            $deleted = $this->vendorPayoutAccountRepository->deleteOne($id);

            if (! $deleted) {
                throw new Exception(__('basemodule::app.delete-failed'));
            }

            return true;
        }, 3);
    }

    /**
     * Mark a payout account as verified (admin-only).
     *
     * @throws Exception when the account is not found
     */
    public function verify(int $id, int $destinationRevision, string $evidenceReference, int $verifiedById): VendorPayoutAccount
    {
        $evidenceReference = trim($evidenceReference);
        if ($evidenceReference === '' || $verifiedById < 1) {
            throw ValidationException::withMessages([
                'evidence_reference' => __('vendor::app.admin.vendor_payout_accounts.verification-evidence-required'),
            ]);
        }

        return DB::transaction(function () use ($id, $destinationRevision, $evidenceReference, $verifiedById): VendorPayoutAccount {
            $account = $this->vendorPayoutAccountRepository->lockById($id);
            if ($account->destination_revision !== $destinationRevision) {
                throw new PayoutAccountDestinationChangedException(__('vendor::app.admin.vendor_payout_accounts.destination-changed'));
            }

            $this->assertApprovedRelationship($account);
            if ($account->hasCurrentVerification()) {
                if (! $this->vendorPayoutAccountRepository->isVerificationReplay($account, $evidenceReference, $verifiedById)) {
                    throw new PayoutAccountDestinationChangedException(__('vendor::app.admin.vendor_payout_accounts.verification-already-recorded'));
                }

                return $account;
            }

            $this->vendorPayoutAccountRepository->recordVerification($account, $evidenceReference, $verifiedById);

            return $account;
        }, 3);
    }

    /**
     * Remove verification from a payout account (admin-only).
     *
     * @throws Exception when the account is not found
     */
    public function unverify(int $id): VendorPayoutAccount
    {
        return DB::transaction(function () use ($id): VendorPayoutAccount {
            $account = $this->vendorPayoutAccountRepository->lockById($id);
            if ($account->getRawOriginal('is_verified')) {
                $this->invalidateVerification($account);
                if (! $account->save()) {
                    throw new Exception(__('basemodule::app.update-failed'));
                }
            }

            return $account;
        }, 3);
    }

    /**
     * Find a payout account scoped to a vendor (404 on cross-vendor).
     *
     * @throws Exception
     */
    public function findOneByVendorId(int $vendorId, int $id, array $with = []): VendorPayoutAccount
    {
        $account = $this->vendorPayoutAccountRepository->findOneByVendorId($vendorId, $id, $with);

        if (! $account) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return $account;
    }

    /**
     * Find a payout account dual-scoped to a vendor AND resolved tenant
     * workspace (404 on cross-vendor OR cross-tenant — Constitution Principle
     * IV). The active workspace is set by `ResolveVendorTenantMiddleware`.
     *
     * @throws Exception
     */
    public function findOneByVendorAndTenantId(int $vendorId, int $tenantId, int $id, array $with = []): VendorPayoutAccount
    {
        $account = $this->vendorPayoutAccountRepository->findOneByVendorAndTenantId($vendorId, $tenantId, $id, $with);

        if (! $account) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return $account;
    }

    /**
     * List payout accounts scoped to a vendor.
     */
    public function listByVendorId(
        int $vendorId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator {
        return $this->vendorPayoutAccountRepository
            ->listByVendorId($vendorId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate(ApiPagination::limit($perPage));
    }

    /**
     * List payout accounts dual-scoped to a vendor AND resolved tenant
     * workspace (Constitution Principle IV). The active workspace is set by
     * `ResolveVendorTenantMiddleware`.
     */
    public function listByVendorAndTenantId(
        int $vendorId,
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator {
        return $this->vendorPayoutAccountRepository
            ->listByVendorAndTenantId($vendorId, $tenantId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate(ApiPagination::limit($perPage));
    }

    /**
     * Find a payout account scoped to a tenant (404 on cross-tenant).
     *
     * @throws Exception
     */
    public function findOneByTenantId(int $tenantId, int $id, array $with = []): VendorPayoutAccount
    {
        $account = $this->vendorPayoutAccountRepository->findOneByTenantId($tenantId, $id, $with);

        if (! $account) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return $account;
    }

    public function lockOneByTenantId(int $tenantId, int $id): VendorPayoutAccount
    {
        $account = $this->vendorPayoutAccountRepository->lockById($id, $tenantId);
        if ($account->hasCurrentVerification() && ! $this->vendorPayoutAccountRepository->hasMatchingVerification($account)) {
            // A missing or inconsistent receipt must fail closed for new transfer instructions.
            $account->setAttribute('is_verified', 0);
        }

        return $account;
    }

    /**
     * List payout accounts scoped to a tenant.
     */
    public function listByTenantId(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator {
        return $this->vendorPayoutAccountRepository
            ->listByTenantId($tenantId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate(ApiPagination::limit($perPage));
    }

    private function updateLockedAccount(VendorPayoutAccount $account, array $data): bool
    {
        $data = Arr::only($data, self::DESTINATION_FIELDS);
        foreach (['tenant_id', 'vendor_id'] as $ownerField) {
            if (array_key_exists($ownerField, $data)) {
                $data[$ownerField] = (int) $data[$ownerField];
            }
        }
        $changes = array_filter($data, fn ($value, $field) => $value !== $account->getAttribute($field), ARRAY_FILTER_USE_BOTH);
        if ($changes === []) {
            return true;
        }

        $account->fill($changes);
        if ($account->isDirty(['tenant_id', 'vendor_id'])) {
            $this->assertApprovedRelationship($account);
        }
        $this->invalidateVerification($account);

        if (! $account->save()) {
            throw new Exception(__('basemodule::app.update-failed'));
        }

        return true;
    }

    private function invalidateVerification(VendorPayoutAccount $account): void
    {
        $account->forceFill([
            'is_verified' => 0,
            'destination_revision' => $account->destination_revision + 1,
            'verification_version' => null,
            'verified_at' => null,
        ]);
    }

    private function assertApprovedRelationship(VendorPayoutAccount $account): void
    {
        if (! $this->vendorPayoutAccountRepository->hasApprovedRelationship((int) $account->tenant_id, (int) $account->vendor_id)) {
            throw ValidationException::withMessages([
                'vendor_id' => __('vendor::app.admin.vendor_payout_accounts.unapproved-relationship'),
            ]);
        }
    }

    /**
     * Whether a QueryException represents a unique-constraint violation
     * (SQLSTATE 23000). Used to map race-condition inserts to a 422.
     */
    protected function isUniqueViolation(QueryException $e): bool
    {
        $sqlState = $e->getCode();

        // PDO SQLSTATE 23000 == integrity constraint violation.
        return $sqlState === '23000';
    }
}
