<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Tenant\App\Contracts\TenantRepositoryInterface;
use Modules\Tenant\App\Contracts\TenantSupportSessionInterface;
use Modules\Tenant\App\Contracts\TenantSupportSessionRepositoryInterface;
use Modules\Tenant\App\Models\TenantSupportSession;
use Modules\Tenant\App\Support\TenantSupportAvailability;

final readonly class TenantSupportSessionService implements TenantSupportSessionInterface
{
    public function __construct(private TenantRepositoryInterface $tenants, private TenantSupportSessionRepositoryInterface $sessions,
        private AuditLogServiceInterface $audit) {}

    public function open(int $tenantId, Admin $requester, string $reason): TenantSupportSession
    {
        return DB::transaction(function () use ($tenantId, $requester, $reason): TenantSupportSession {
            $actor = $this->authorizedActor($requester);
            $tenant = $this->tenants->lifecycleTenant($tenantId, lock: true);
            $session = $this->sessions->openFor((int) $tenant->id, $actor, (string) Str::uuid(), $reason);
            $this->audit->recordTransactional($tenantId, 'tenant_support.opened', $tenant,
                ['session_id' => $session->public_id, 'reason' => $session->reason, 'expires_at' => $session->expires_at->toIso8601String()], $actor);

            return $session;
        }, 3);
    }

    public function view(int $tenantId, string $sessionId, Admin $requester): array
    {
        return DB::transaction(function () use ($tenantId, $sessionId, $requester): array {
            $actor = $this->authorizedActor($requester);
            $session = $this->sessions->activeFor($tenantId, $sessionId, $actor);
            $tenant = $this->tenants->lifecycleTenant($tenantId);
            $counts = $this->sessions->counts($tenantId);
            $this->audit->recordTransactional($tenantId, 'tenant_support.viewed', $tenant, ['session_id' => $session->public_id], $actor);

            return [$session, ['id' => $tenantId, 'name' => $tenant->name, 'code' => $tenant->code,
                'lifecycle_state' => $tenant->lifecycleState(), 'launch_required' => (bool) $tenant->launch_required,
                'launched_at' => $tenant->launched_at?->toIso8601String()], $counts];
        }, 3);
    }

    public function revoke(int $tenantId, string $sessionId, Admin $requester): void
    {
        DB::transaction(function () use ($tenantId, $sessionId, $requester): void {
            $actor = $this->authorizedActor($requester);
            $session = $this->sessions->activeFor($tenantId, $sessionId, $actor);
            $tenant = $this->tenants->lifecycleTenant($tenantId);
            $session->update(['revoked_at' => now()]);
            $this->audit->recordTransactional($tenantId, 'tenant_support.revoked', $tenant, ['session_id' => $session->public_id], $actor);
        }, 3);
    }

    private function authorizedActor(Admin $requester): Admin
    {
        abort_unless(TenantSupportAvailability::enabled(), 404);
        $actor = $this->sessions->actor((int) $requester->id);
        abort_unless($actor->token_version === $requester->token_version && $actor->hasPermission('tenants.support-access'), 403);

        return $actor;
    }
}
