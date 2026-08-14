<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Services;

use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Vendor\App\Contracts\VendorPayoutAccountServiceInterface;
use Modules\Vendor\App\Exceptions\DuplicatePayoutAccountException;
use Modules\Vendor\App\Models\VendorPayoutAccount;
use Modules\Vendor\App\Repositories\VendorPayoutAccountRepository;

class VendorPayoutAccountService extends BaseService implements VendorPayoutAccountServiceInterface
{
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
                $account = $this->vendorPayoutAccountRepository->createOne($data);

                if (! $account) {
                    throw new Exception(__('basemodule::app.create-failed'));
                }

                return $account;
            });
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
        unset($data['is_verified']);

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
            return DB::transaction(function () use ($data, $id) {
                $account = $this->vendorPayoutAccountRepository->getOneById($id);

                if (! $account) {
                    throw new Exception(__('basemodule::app.not-found'));
                }

                // BUG-001: verification is an invariant tied to the exact
                // destination it was granted for. Any change to the provider
                // or external reference invalidates prior verification in the
                // same committed write — unless the caller explicitly set
                // is_verified in this same request.
                if ($this->destinationChanged($account, $data) && ! array_key_exists('is_verified', $data)) {
                    $data['is_verified'] = false;
                }

                $updated = $this->vendorPayoutAccountRepository->updateOne($data, $id);

                if (! $updated) {
                    throw new Exception(__('basemodule::app.update-failed'));
                }

                return true;
            });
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
        unset($data['tenant_id'], $data['is_verified']);

        return DB::transaction(function () use ($data, $id, $vendorId, $tenantId) {
            // Ensure the record belongs to the acting vendor AND the active
            // tenant workspace (404 on miss — never 403).
            $account = $this->findOneByVendorAndTenantId($vendorId, $tenantId, $id);

            // BUG-001: a vendor-submitted change to the payout destination
            // must invalidate any prior admin verification atomically, so a
            // redirected destination can never be treated as still verified.
            if ($this->destinationChanged($account, $data)) {
                $data['is_verified'] = false;
            }

            try {
                $updated = $this->vendorPayoutAccountRepository->updateOne($data, $id);

                if (! $updated) {
                    throw new Exception(__('basemodule::app.update-failed'));
                }

                return true;
            } catch (QueryException $e) {
                if ($this->isUniqueViolation($e)) {
                    throw new DuplicatePayoutAccountException(
                        __('vendor::app.vendor.vendor_payout_accounts.duplicate-account')
                    );
                }

                throw $e;
            }
        });
    }

    /**
     * Delete a payout account (admin surface).
     *
     * @throws Exception
     */
    public function deleteOne(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $account = $this->vendorPayoutAccountRepository->getOneById($id);

            if (! $account) {
                throw new Exception(__('basemodule::app.not-found'));
            }

            $deleted = $this->vendorPayoutAccountRepository->deleteOne($id);

            if (! $deleted) {
                throw new Exception(__('basemodule::app.delete-failed'));
            }

            return true;
        });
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
            $this->findOneByVendorAndTenantId($vendorId, $tenantId, $id);

            $deleted = $this->vendorPayoutAccountRepository->deleteOne($id);

            if (! $deleted) {
                throw new Exception(__('basemodule::app.delete-failed'));
            }

            return true;
        });
    }

    /**
     * Mark a payout account as verified (admin-only).
     *
     * @throws Exception when the account is not found
     */
    public function verify(int $id): VendorPayoutAccount
    {
        return $this->setVerification($id, true);
    }

    /**
     * Remove verification from a payout account (admin-only).
     *
     * @throws Exception when the account is not found
     */
    public function unverify(int $id): VendorPayoutAccount
    {
        return $this->setVerification($id, false);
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
            ->paginate($perPage);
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
            ->paginate($perPage);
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
            ->paginate($perPage);
    }

    /**
     * Flip a payout account's verification flag (admin-only path).
     *
     * @throws Exception when the account is not found
     */
    protected function setVerification(int $id, bool $verified): VendorPayoutAccount
    {
        $account = $this->vendorPayoutAccountRepository->getOneById($id);

        if (! $account) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        $account->update(['is_verified' => $verified]);

        return $account->fresh();
    }

    /**
     * Whether the submitted data changes the verification-sensitive
     * destination (provider or external_account_reference) of an existing
     * payout account. Only keys actually present in $data are compared, so a
     * partial update that omits a field never falsely reports a change.
     */
    protected function destinationChanged(VendorPayoutAccount $account, array $data): bool
    {
        foreach (['provider', 'external_account_reference'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== $account->{$field}) {
                return true;
            }
        }

        return false;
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
