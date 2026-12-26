<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdminInvitation;

interface TenantAdminInvitationRepositoryInterface
{
    public function paginateForTenant(int $tenantId, int $perPage): LengthAwarePaginator;

    public function lockInvitation(int $tenantId, int $id): TenantAdminInvitation;

    public function lockByToken(int $tenantId, string $tokenHash): ?TenantAdminInvitation;

    public function hasPending(int $tenantId, string $email, string $phone, ?int $exceptId): bool;

    public function issue(int $tenantId, array $attributes): TenantAdminInvitation;

    public function persist(TenantAdminInvitation $invitation, array $changes = []): void;

    public function activeTenant(int $tenantId): ?Tenant;
}
