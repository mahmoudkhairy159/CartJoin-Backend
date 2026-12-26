<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Services;

use App\Support\ApiPagination;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Tenant\App\Contracts\BranchStaffAccessInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Contracts\TenantAdminInvitationRepositoryInterface;
use Modules\TenantAdmin\App\Contracts\TenantAdminInvitationServiceInterface;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantAdminInvitation;
use Modules\TenantAdmin\App\Notifications\TenantAdminInvitationNotification;

final readonly class TenantAdminInvitationService implements TenantAdminInvitationServiceInterface
{
    public function __construct(
        private TenantAdminInvitationRepositoryInterface $invitations,
        private TenantAdminServiceInterface $staff,
        private TenantStaffPolicy $policy,
        private AuditLogServiceInterface $audit,
        private BranchStaffAccessInterface $branches,
    ) {}

    public function list(TenantAdmin $actor, int $perPage): LengthAwarePaginator
    {
        return $this->invitations->forTenant((int) $actor->tenant_id)->latest('id')->paginate(ApiPagination::limit($perPage));
    }

    public function invite(TenantAdmin $actor, array $data): TenantAdminInvitation
    {
        return DB::transaction(function () use ($actor, $data): TenantAdminInvitation {
            $tenantId = (int) $actor->tenant_id;
            $this->policy->lockTenants($tenantId);
            $actor = $this->policy->actor($tenantId, (int) $actor->id, 'tenant-admins.create');
            $this->policy->assertCanAssign($actor, $tenantId, (int) $data['role_id']);
            if (isset($data['branch_ids'])) {
                $data['branch_ids'] = $this->branches->validateAssignment($tenantId, $actor, $data['branch_ids']);
            }
            $this->assertIdentityAvailable($tenantId, $data['email'], $data['phone']);

            $this->assertNoPendingInvitation($tenantId, $data['email'], $data['phone']);

            $token = Str::random(64);
            $invitation = $this->invitations->forTenant($tenantId)->create([
                ...$data,
                'tenant_id' => $tenantId,
                'invited_by_id' => $actor->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours((int) config('tenantadmin.invite_expiry_hours', 48)),
            ]);
            $this->audit->recordTransactional($tenantId, 'tenant_staff_invited', $invitation, ['role_id' => $invitation->role_id], $actor);
            $this->send($invitation, $token);

            return $invitation;
        });
    }

    public function resend(TenantAdmin $actor, int $invitationId): TenantAdminInvitation
    {
        return DB::transaction(function () use ($actor, $invitationId): TenantAdminInvitation {
            $tenantId = (int) $actor->tenant_id;
            $this->policy->lockTenants($tenantId);
            $actor = $this->policy->actor($tenantId, (int) $actor->id, 'tenant-admins.create');
            $invitation = $this->invitations->forTenant($tenantId)->findOrFail($invitationId);
            $this->assertOpen($invitation);
            $this->policy->assertCanAssign($actor, $tenantId, (int) $invitation->role_id);
            if ($invitation->branch_ids !== null) {
                $this->branches->validateAssignment($tenantId, $actor, $invitation->branch_ids);
            }
            $this->assertIdentityAvailable($tenantId, $invitation->email, $invitation->phone);
            $this->assertNoPendingInvitation($tenantId, $invitation->email, $invitation->phone, $invitationId);

            $token = Str::random(64);
            $invitation->update([
                'invited_by_id' => $actor->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours((int) config('tenantadmin.invite_expiry_hours', 48)),
            ]);
            $this->audit->recordTransactional($tenantId, 'tenant_staff_invitation_resent', $invitation, [], $actor);
            $this->send($invitation, $token);

            return $invitation;
        });
    }

    public function revoke(TenantAdmin $actor, int $invitationId): void
    {
        DB::transaction(function () use ($actor, $invitationId): void {
            $tenantId = (int) $actor->tenant_id;
            $this->policy->lockTenants($tenantId);
            $actor = $this->policy->actor($tenantId, (int) $actor->id, 'tenant-admins.destroy');
            $invitation = $this->invitations->forTenant($tenantId)->findOrFail($invitationId);
            if ($invitation->accepted_at !== null) {
                throw ValidationException::withMessages(['invitation' => __('tenantadmin::app.staff.invitation-invalid')]);
            }
            if ($invitation->revoked_at !== null) {
                return;
            }
            $this->policy->assertCanAssign($actor, $tenantId, $invitation->role_id);
            $invitation->update(['revoked_at' => now()]);
            $this->audit->recordTransactional($tenantId, 'tenant_staff_invitation_revoked', $invitation, [], $actor);
        });
    }

    public function accept(Tenant $tenant, string $token, string $password): void
    {
        $tenantId = (int) $tenant->id;
        DB::transaction(function () use ($tenantId, $token, $password): void {
            $this->policy->lockTenants($tenantId);
            if (! Tenant::withoutActiveScope()->where('is_active', 1)->whereKey($tenantId)->exists()) {
                throw ValidationException::withMessages(['token' => __('tenantadmin::app.staff.invitation-invalid')]);
            }
            $invitation = $this->invitations->forTenant($tenantId)->where('token_hash', hash('sha256', $token))->first();
            if ($invitation === null || $invitation->status() !== 'pending' || $invitation->role_id === null) {
                throw ValidationException::withMessages(['token' => __('tenantadmin::app.staff.invitation-invalid')]);
            }
            try {
                $actor = $this->policy->actor($tenantId, (int) $invitation->invited_by_id, 'tenant-admins.create');
                $this->policy->assertCanAssign($actor, $tenantId, (int) $invitation->role_id);
            } catch (AuthorizationException) {
                throw ValidationException::withMessages(['token' => __('tenantadmin::app.staff.invitation-invalid')]);
            }
            $this->assertIdentityAvailable($tenantId, $invitation->email, $invitation->phone);
            $admin = $this->staff->createOne([
                'tenant_id' => $tenantId,
                'role_id' => (int) $invitation->role_id,
                'name' => $invitation->name,
                'email' => $invitation->email,
                'phone' => $invitation->phone,
                'email_verified_at' => now(),
                'password' => $password,
            ], $actor);
            if ($invitation->branch_ids !== null) {
                $this->branches->replace($tenantId, (int) $admin->id, true, $invitation->branch_ids, $actor);
            }
            $invitation->update(['accepted_by_id' => $admin->id, 'accepted_at' => now()]);
            $this->audit->recordTransactional($tenantId, 'tenant_staff_invitation_accepted', $invitation, ['admin_id' => $admin->id], $admin);
        });
    }

    private function assertOpen(TenantAdminInvitation $invitation): void
    {
        if ($invitation->accepted_at !== null || $invitation->revoked_at !== null || $invitation->role_id === null) {
            throw ValidationException::withMessages(['invitation' => __('tenantadmin::app.staff.invitation-invalid')]);
        }
    }

    private function assertIdentityAvailable(int $tenantId, string $email, string $phone): void
    {
        $this->policy->assertIdentityChanges($tenantId, ['email' => $email, 'phone' => $phone]);
    }

    private function assertNoPendingInvitation(int $tenantId, string $email, string $phone, ?int $exceptId = null): void
    {
        $pending = $this->invitations->forTenant($tenantId)->whereNull('accepted_at')->whereNull('revoked_at')
            ->when($exceptId !== null, fn ($query) => $query->where('id', '!=', $exceptId))
            ->where('expires_at', '>', now())
            ->where(fn ($query) => $query->where('email', $email)->orWhere('phone', $phone))
            ->exists();
        if ($pending) {
            throw ValidationException::withMessages(['email' => __('tenantadmin::app.staff.invitation-exists')]);
        }
    }

    private function send(TenantAdminInvitation $invitation, string $token): void
    {
        $tenant = Tenant::query()->findOrFail($invitation->tenant_id);
        $configuredUrl = Str::before((string) config('tenantadmin.invite_accept_url'), '#');
        $url = str_replace('{tenant}', rawurlencode(strtolower($tenant->code)), $configuredUrl);
        $link = url($url).(str_contains($url, '?') ? '&' : '?').http_build_query([
            'workspace' => $tenant->code,
        ]).'#token='.rawurlencode($token);

        Notification::route('mail', $invitation->email)->notify(new TenantAdminInvitationNotification(
            (int) $tenant->id,
            (int) $invitation->id,
            $invitation->token_hash,
            (string) $tenant->name,
            $link,
        ));
    }
}
