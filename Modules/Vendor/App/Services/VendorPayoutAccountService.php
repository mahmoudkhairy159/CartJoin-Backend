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
    ) {
        $this->model = new VendorPayoutAccount;
    }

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
     * Create a payout account for a specific vendor (vendor-portal surface).
     * `vendor_id` is forced from the authenticated vendor; `is_verified` is
     * always stripped — verification is admin-only.
     *
     * @throws DuplicatePayoutAccountException|Exception
     */
    public function createForVendor(array $data, int $vendorId): VendorPayoutAccount
    {
        $data['vendor_id'] = $vendorId;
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
     * Update a payout account scoped to a vendor. `tenant_id` is immutable
     * (moving an account between tenants would break the unique pairing) and
     * `is_verified` is stripped — verification is admin-only.
     *
     * @throws Exception
     */
    public function updateForVendor(array $data, int $id, int $vendorId): bool
    {
        unset($data['tenant_id'], $data['is_verified']);

        return DB::transaction(function () use ($data, $id, $vendorId) {
            // Ensure the record belongs to the acting vendor (404 on miss).
            $this->findOneByVendorId($vendorId, $id);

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
     * Delete a payout account scoped to a vendor.
     *
     * @throws Exception
     */
    public function deleteForVendor(int $id, int $vendorId): bool
    {
        return DB::transaction(function () use ($id, $vendorId) {
            // Ensure the record belongs to the acting vendor (404 on miss).
            $this->findOneByVendorId($vendorId, $id);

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
