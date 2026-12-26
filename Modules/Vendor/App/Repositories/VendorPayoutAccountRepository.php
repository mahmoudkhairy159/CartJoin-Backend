<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Vendor\App\Contracts\VendorPayoutAccountRepositoryInterface;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\VendorPayoutAccount;
use RuntimeException;

class VendorPayoutAccountRepository extends CustomBaseRepository implements VendorPayoutAccountRepositoryInterface
{
    public function model(): string
    {
        return VendorPayoutAccount::class;
    }

    /**
     * No file uploads on this model.
     */
    public function fileFields(): array
    {
        return [];
    }

    public function lockById(int $id, ?int $tenantId = null, ?int $vendorId = null): VendorPayoutAccount
    {
        return VendorPayoutAccount::query()
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->when($vendorId !== null, fn ($query) => $query->where('vendor_id', $vendorId))
            ->lockForUpdate()
            ->findOrFail($id);
    }

    public function hasApprovedRelationship(int $tenantId, int $vendorId): bool
    {
        return DB::table('tenant_vendors')
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('status', TenantVendorStatus::APPROVED->value)
            ->exists();
    }

    public function recordVerification(VendorPayoutAccount $account, string $evidenceReference, int $verifiedById): void
    {
        $version = Str::uuid()->toString();
        $verifiedAt = now();

        $inserted = DB::table('vendor_payout_account_verifications')->insert([
            'version' => $version,
            'tenant_id' => $account->tenant_id,
            'vendor_id' => $account->vendor_id,
            'payout_account_id' => $account->id,
            'destination_revision' => $account->destination_revision,
            'provider' => $account->provider,
            'destination_fingerprint' => $this->fingerprint($account, app('encrypter')->getKey()),
            'verified_by_id' => $verifiedById,
            'verified_at' => $verifiedAt,
            'evidence_reference' => Crypt::encryptString($evidenceReference),
        ]);

        if (! $inserted || ! $account->forceFill([
            'is_verified' => 1,
            'verification_version' => $version,
            'verified_at' => $verifiedAt,
        ])->save()) {
            throw new RuntimeException(__('basemodule::app.update-failed'));
        }
    }

    public function hasMatchingVerification(VendorPayoutAccount $account): bool
    {
        return $this->currentVerification($account)->lockForUpdate()->first(['version']) !== null;
    }

    public function isVerificationReplay(VendorPayoutAccount $account, string $evidenceReference, int $verifiedById): bool
    {
        $stored = $this->currentVerification($account)
            ->where('verified_by_id', $verifiedById)
            ->value('evidence_reference');

        return is_string($stored) && hash_equals(Crypt::decryptString($stored), $evidenceReference);
    }

    private function currentVerification(VendorPayoutAccount $account): QueryBuilder
    {
        return DB::table('vendor_payout_account_verifications')
            ->where('version', $account->verification_version)
            ->where('tenant_id', $account->tenant_id)
            ->where('vendor_id', $account->vendor_id)
            ->where('payout_account_id', $account->id)
            ->where('destination_revision', $account->destination_revision)
            ->whereIn('destination_fingerprint', array_map(
                fn (string $key): string => $this->fingerprint($account, $key),
                app('encrypter')->getAllKeys(),
            ));
    }

    private function fingerprint(VendorPayoutAccount $account, string $key): string
    {
        $destination = json_encode([
            $account->tenant_id,
            $account->vendor_id,
            $account->id,
            $account->destination_revision,
            $account->provider,
            $account->external_account_reference,
        ], JSON_THROW_ON_ERROR);

        return hash_hmac('sha256', $destination, $key);
    }

    /**
     * List payout accounts for a specific vendor. Returns an unexecuted Builder.
     */
    public function listByVendorId(
        int $vendorId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder {
        $query = $this->model->where('vendor_id', $vendorId)->filter($filters);

        if (! empty($selected)) {
            $query->select($selected);
        }

        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * List payout accounts scoped to a vendor AND a resolved tenant workspace
     * (Constitution Principle IV dual-scoping). `tenant_id` always comes from
     * the request-merged workspace set by `ResolveVendorTenantMiddleware`,
     * never the body. Returns an unexecuted Builder.
     */
    public function listByVendorAndTenantId(
        int $vendorId,
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder {
        $query = $this->model
            ->where('vendor_id', $vendorId)
            ->where('tenant_id', $tenantId)
            ->filter($filters);

        if (! empty($selected)) {
            $query->select($selected);
        }

        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Find a payout account scoped to a vendor. Returns null for cross-vendor
     * access (mapped to 404, never 403 — Principle I analogue).
     */
    public function findOneByVendorId(int $vendorId, int $id, array $with = []): ?VendorPayoutAccount
    {
        return $this->model
            ->where('vendor_id', $vendorId)
            ->where('id', $id)
            ->when(! empty($with), fn ($q) => $q->with($with))
            ->first();
    }

    /**
     * Find a payout account scoped to a vendor AND a resolved tenant workspace
     * (Constitution Principle IV dual-scoping). A payout account belonging to
     * Tenant A is invisible when the active workspace is Tenant B, even though
     * both rows share the same `vendor_id`. Returns null → 404, never 403.
     */
    public function findOneByVendorAndTenantId(int $vendorId, int $tenantId, int $id, array $with = []): ?VendorPayoutAccount
    {
        return $this->model
            ->where('vendor_id', $vendorId)
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->when(! empty($with), fn ($q) => $q->with($with))
            ->first();
    }

    /**
     * List payout accounts tied to a tenant's marketplace. Returns an
     * unexecuted Builder.
     */
    public function listByTenantId(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Builder {
        $query = $this->model->where('tenant_id', $tenantId)->filter($filters);

        if (! empty($selected)) {
            $query->select($selected);
        }

        if (! empty($with)) {
            $query->with($with);
        }

        if (! empty($withCount)) {
            $query->withCount($withCount);
        }

        if ($sortBy) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderBy('created_at', $sortDirection);
        }

        return $query;
    }

    /**
     * Find a payout account scoped to a tenant. Returns null for cross-tenant
     * access (mapped to 404, never 403).
     */
    public function findOneByTenantId(int $tenantId, int $id, array $with = []): ?VendorPayoutAccount
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->when(! empty($with), fn ($q) => $q->with($with))
            ->first();
    }

    public function persistAccount(VendorPayoutAccount $account): void
    {
        if (! $account->save()) {
            throw new RuntimeException(__('basemodule::app.update-failed'));
        }
    }
}
