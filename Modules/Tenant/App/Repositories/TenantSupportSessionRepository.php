<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Tenant\App\Contracts\TenantSupportSessionRepositoryInterface;
use Modules\Tenant\App\Enums\TenantBranchStatus;
use Modules\Tenant\App\Models\TenantSupportSession;

final class TenantSupportSessionRepository extends CustomBaseRepository implements TenantSupportSessionRepositoryInterface
{
    public function model(): string
    {
        return TenantSupportSession::class;
    }

    public function actor(int $id): Admin
    {
        return Admin::query()->where('is_active', 1)->where('blocked', 0)->findOrFail($id);
    }

    public function openFor(int $tenantId, Admin $actor, string $id, string $reason): TenantSupportSession
    {
        $session = TenantSupportSession::create(['tenant_id' => $tenantId, 'admin_id' => $actor->id, 'public_id' => $id,
            'admin_token_version' => $actor->token_version, 'reason' => $reason, 'expires_at' => now()->addMinutes(15)]);
        if (! $session->exists) {
            throw new \RuntimeException('Support session creation was rejected.');
        }

        return $session;
    }

    public function activeFor(int $tenantId, string $sessionId, Admin $actor): TenantSupportSession
    {
        return TenantSupportSession::query()->where('tenant_id', $tenantId)->where('public_id', $sessionId)
            ->where('admin_id', $actor->id)->where('admin_token_version', $actor->token_version)->whereNull('revoked_at')
            ->where('expires_at', '>', now())->lockForUpdate()->firstOrFail();
    }

    public function counts(int $tenantId): array
    {
        $branches = DB::table('tenant_branches')->where('tenant_id', $tenantId);
        $staff = DB::table('tenant_admins')->where('tenant_id', $tenantId)->whereNull('deleted_by_user_at');

        return [
            'branches' => (clone $branches)->count(),
            'active_branches' => $branches->where('status', TenantBranchStatus::ACTIVE->value)->count(),
            'staff' => (clone $staff)->count(),
            'active_staff' => $staff->where('is_active', 1)->where('blocked', 0)->count(),
        ];
    }

    public function revoke(TenantSupportSession $session): void
    {
        if (! $session->update(['revoked_at' => now()])) {
            throw new \RuntimeException('Support session revocation was rejected.');
        }
    }
}
