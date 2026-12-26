<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Contracts\TenantAdminInvitationRepositoryInterface;
use Modules\TenantAdmin\App\Models\TenantAdminInvitation;

final class TenantAdminInvitationRepository extends CustomBaseRepository implements TenantAdminInvitationRepositoryInterface
{
    public function model(): string
    {
        return TenantAdminInvitation::class;
    }

    private function forTenant(int $tenantId): Builder
    {
        return TenantAdminInvitation::query()->where('tenant_id', $tenantId);
    }

    public function paginateForTenant(int $tenantId, int $perPage): LengthAwarePaginator
    {
        return $this->forTenant($tenantId)->latest('id')->paginate($perPage);
    }

    public function lockInvitation(int $tenantId, int $id): TenantAdminInvitation
    {
        return $this->forTenant($tenantId)->lockForUpdate()->findOrFail($id);
    }

    public function lockByToken(int $tenantId, string $tokenHash): ?TenantAdminInvitation
    {
        return $this->forTenant($tenantId)->where('token_hash', $tokenHash)->lockForUpdate()->first();
    }

    public function hasPending(int $tenantId, string $email, string $phone, ?int $exceptId): bool
    {
        return $this->forTenant($tenantId)->whereNull('accepted_at')->whereNull('revoked_at')
            ->when($exceptId !== null, fn ($query) => $query->where('id', '!=', $exceptId))
            ->where('expires_at', '>', now())
            ->where(fn ($query) => $query->where('email', $email)->orWhere('phone', $phone))
            ->exists();
    }

    public function issue(int $tenantId, array $attributes): TenantAdminInvitation
    {
        $invitation = new TenantAdminInvitation(['tenant_id' => $tenantId] + $attributes);
        $this->persist($invitation);

        return $invitation;
    }

    public function persist(TenantAdminInvitation $invitation, array $changes = []): void
    {
        if (! $invitation->fill($changes)->save()) {
            throw new \RuntimeException('Tenant invitation was not saved.');
        }
    }

    public function activeTenant(int $tenantId): ?Tenant
    {
        return Tenant::query()->where('is_active', 1)->find($tenantId);
    }
}
