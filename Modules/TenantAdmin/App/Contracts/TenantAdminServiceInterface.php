<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobType;
use Modules\TenantAdmin\App\Models\TenantAdmin;

interface TenantAdminServiceInterface extends BaseServiceInterface
{
    public function createOne(array $data, ?TenantAdmin $actor = null, bool $includeRequestImage = true): TenantAdmin;

    public function notificationRecipients(int $tenantId, string $permission): Collection;

    public function ownersForTenant(int $tenantId): Collection;

    public function listTenantAdmins(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator;

    public function setTenantAdminFcmToken(array $data): mixed;

    /**
     * REQ-028-007: optional $tenantId enforces tenant ownership at the Service
     * layer (defense-in-depth) — when passed, a cross-tenant id throws
     * not-found instead of mutating another tenant's admin. Null = the caller
     * is a cross-tenant surface (Platform Admin) by design.
     */
    public function updateOne(array $data, int $id, ?int $tenantId = null): bool;

    public function deleteOne(int $id, ?int $tenantId = null): bool;

    public function deactivateAdmin(int $id, ?int $tenantId = null): bool;

    public function restoreTenantAdminAccount(int $id, ?int $tenantId = null): mixed;

    public function toggleIsActive(int $id, ?int $tenantId = null): bool;

    /**
     * Atomically replace the tenant's owner set: demote every admin on the
     * tenant, then promote exactly $ownerIds. Either the complete
     * replacement commits or the previous owner set is left unchanged.
     */
    public function replaceOwners(int $tenantId, array $ownerIds): void;

    public function transferOwnership(int $tenantId, int $newOwnerId, string $reason, TenantAdmin $actor): void;

    public function deleteOwnAccount(TenantAdmin $actor): bool;

    public function export(array $filters = [], int $chunkSize = 1000, ?int $requesterId = null, string $requesterGuard = 'admin-api'): array;

    /**
     * $requesterGuard pins ownership to the (guard, id) pair; $tenantId, when
     * given, additionally requires the job to belong to that tenant.
     */
    public function showExportJob(string $publicId, ?int $requesterId, string $requesterGuard = 'admin-api', ?int $tenantId = null, TenantAdminExportJobType $type = TenantAdminExportJobType::EXPORT): array;

    public function downloadExportJob(string $publicId, ?int $requesterId, string $requesterGuard = 'admin-api', ?int $tenantId = null): array;

    public function validateImport(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true, ?int $requesterId = null): array;
}
