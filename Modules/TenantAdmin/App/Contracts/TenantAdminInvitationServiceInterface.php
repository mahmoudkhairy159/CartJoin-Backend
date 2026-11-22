<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantAdminInvitation;

interface TenantAdminInvitationServiceInterface
{
    public function list(TenantAdmin $actor, int $perPage): LengthAwarePaginator;

    public function invite(TenantAdmin $actor, array $data): TenantAdminInvitation;

    public function resend(TenantAdmin $actor, int $invitationId): TenantAdminInvitation;

    public function revoke(TenantAdmin $actor, int $invitationId): void;

    public function accept(Tenant $tenant, string $token, string $password): void;
}
