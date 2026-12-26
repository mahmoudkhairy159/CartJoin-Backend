<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Services;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\VendorAdmin\App\Contracts\VendorAdminInviteRepositoryInterface;
use Modules\VendorAdmin\App\Contracts\VendorAdminInviteServiceInterface;
use Modules\VendorAdmin\App\Contracts\VendorAdminRepositoryInterface;
use Modules\VendorAdmin\App\Contracts\VendorRoleRepositoryInterface;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorAdminInvite;
use Modules\VendorAdmin\App\Models\VendorRole;
use Modules\VendorAdmin\App\Notifications\VendorAdminInviteNotification;

/**
 * GAP-001: vendor-team invitation workflow. A manager invites an email to a
 * vendor/role; the recipient verifies control of the address via a
 * single-use, hashed, expiring token and chooses their own compliant
 * password — a manager never sees or sets the recipient's credential.
 */
class VendorAdminInviteService implements VendorAdminInviteServiceInterface
{
    private const EXPIRES_IN_HOURS = 168; // 7 days

    public function __construct(
        private readonly VendorAdminInviteRepositoryInterface $inviteRepository,
        private readonly VendorAdminRepositoryInterface $staff,
        private readonly VendorRoleRepositoryInterface $roles,
        private readonly VendorAdminPrivilegePolicy $privilegePolicy,
    ) {}

    public function listInvites(int $vendorId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->inviteRepository->getAllForVendor($vendorId, $filters)->paginate(ApiPagination::limit($perPage));
    }

    public function invite(array $data, VendorAdmin $actor, int $tenantId): VendorAdminInvite
    {
        $vendorId = (int) $actor->vendor_id;
        $email = strtolower(trim($data['email']));
        $roleId = isset($data['role_id']) ? (int) $data['role_id'] : null;

        return DB::transaction(function () use ($vendorId, $email, $roleId, $actor, $tenantId) {
            $this->privilegePolicy->lockVendors($vendorId);
            $actor = $this->inviter((int) $actor->id, $vendorId, $tenantId);
            $this->assertEmailAvailable($email);
            $role = $this->grantedRole($roleId, $actor);
            // Re-inviting an email with a still-pending invite refreshes it
            // in place instead of accumulating duplicate rows.
            $invite = $this->inviteRepository->lockOpen($vendorId, $email) ?? new VendorAdminInvite;

            [$token, $tokenHash] = $this->generateToken();

            $payload = [
                'vendor_id' => $vendorId,
                'origin_tenant_id' => $tenantId,
                'email' => $email,
                'role_id' => $roleId,
                'role_grant_fingerprint' => $this->grantFingerprint($role),
                'token_hash' => $tokenHash,
                'expires_at' => now()->addHours(self::EXPIRES_IN_HOURS),
                'accepted_at' => null,
                'revoked_at' => null,
                'invited_by_id' => $actor->id,
                'invited_by_type' => VendorAdmin::class,
            ];

            $this->inviteRepository->persist($invite, $payload);

            DB::afterCommit(fn () => $this->sendInviteEmail($invite, $token, $actor));
            $this->audit('issued', $invite, $actor);

            return $invite;
        });
    }

    public function resend(int $id, VendorAdmin $actor, int $tenantId): VendorAdminInvite
    {
        return DB::transaction(function () use ($id, $actor, $tenantId): VendorAdminInvite {
            $vendorId = (int) $actor->vendor_id;
            $this->privilegePolicy->lockVendors($vendorId);
            $actor = $this->inviter((int) $actor->id, $vendorId, $tenantId);
            $invite = $this->findOwnedInvite($id, $actor);
            if ($invite->accepted_at !== null) {
                throw ValidationException::withMessages(['invite' => __('vendoradmin::app.vendor.vendor_staff.invite.already-accepted')]);
            }
            $this->assertEmailAvailable($invite->email);
            $role = $this->grantedRole($invite->role_id, $actor);
            [$token, $tokenHash] = $this->generateToken();

            $this->inviteRepository->persist($invite, [
                'origin_tenant_id' => $tenantId,
                'role_grant_fingerprint' => $this->grantFingerprint($role),
                'token_hash' => $tokenHash,
                'expires_at' => now()->addHours(self::EXPIRES_IN_HOURS),
                'revoked_at' => null,
                'invited_by_id' => $actor->id,
                'invited_by_type' => VendorAdmin::class,
            ]);
            DB::afterCommit(fn () => $this->sendInviteEmail($invite, $token, $actor));
            $this->audit('reissued', $invite, $actor);

            return $invite;
        });
    }

    public function revoke(int $id, VendorAdmin $actor): bool
    {
        return DB::transaction(function () use ($id, $actor): bool {
            $vendorId = (int) $actor->vendor_id;
            $this->privilegePolicy->lockVendors($vendorId);
            $actor = $this->privilegePolicy->currentActor((int) $actor->id, $vendorId, 'vendor-staff.destroy');
            $invite = $this->findOwnedInvite($id, $actor);
            if ($invite->accepted_at !== null) {
                throw ValidationException::withMessages(['invite' => __('vendoradmin::app.vendor.vendor_staff.invite.already-accepted')]);
            }

            $this->inviteRepository->persist($invite, ['revoked_at' => now()]);
            $this->audit('revoked', $invite, $actor);

            return true;
        });
    }

    public function accept(string $token, array $data): VendorAdmin
    {
        $tokenHash = hash('sha256', $token);
        $vendorId = $this->inviteRepository->vendorForToken($tokenHash);
        if ($vendorId === null) {
            throw ValidationException::withMessages(['invite' => __('vendoradmin::app.vendor.vendor_staff.invite.invalid-token')]);
        }

        return DB::transaction(function () use ($tokenHash, $vendorId, $data) {
            $this->privilegePolicy->lockVendors($vendorId);
            // Row-locked so two concurrent acceptances of the same token
            // cannot both pass the accepted_at/revoked_at/expiry checks.
            $invite = $this->inviteRepository->lockByToken($vendorId, $tokenHash);

            if ($invite === null) {
                throw ValidationException::withMessages(['invite' => __('vendoradmin::app.vendor.vendor_staff.invite.invalid-token')]);
            }

            if ($invite->accepted_at !== null) {
                throw ValidationException::withMessages(['invite' => __('vendoradmin::app.vendor.vendor_staff.invite.already-accepted')]);
            }

            if ($invite->revoked_at !== null) {
                throw ValidationException::withMessages(['invite' => __('vendoradmin::app.vendor.vendor_staff.invite.revoked')]);
            }

            if ($invite->expires_at === null || $invite->expires_at->isPast()) {
                throw ValidationException::withMessages(['invite' => __('vendoradmin::app.vendor.vendor_staff.invite.expired')]);
            }

            if ($invite->origin_tenant_id === null || $invite->role_grant_fingerprint === null
                || $invite->invited_by_type !== VendorAdmin::class) {
                throw ValidationException::withMessages(['invite' => __('vendoradmin::app.vendor.vendor_staff.invite.grant-changed')]);
            }
            $inviter = $this->inviter((int) $invite->invited_by_id, $vendorId, (int) $invite->origin_tenant_id);
            $role = $this->grantedRole($invite->role_id, $inviter);
            if (! hash_equals($invite->role_grant_fingerprint, $this->grantFingerprint($role))) {
                throw ValidationException::withMessages(['invite' => __('vendoradmin::app.vendor.vendor_staff.invite.grant-changed')]);
            }
            $this->assertEmailAvailable($invite->email);

            $vendorAdmin = $this->staff->createOne([
                'vendor_id' => $invite->vendor_id,
                'role_id' => $invite->role_id,
                'name' => $data['name'],
                'email' => $invite->email,
                'password' => $data['password'],
                'is_active' => 1,
                'is_owner' => 0,
            ]);

            if (! $vendorAdmin instanceof VendorAdmin) {
                throw new \RuntimeException('Vendor staff account was not saved.');
            }
            $this->inviteRepository->persist($invite, ['accepted_at' => now()]);
            $this->audit('accepted', $invite, $vendorAdmin);

            return $vendorAdmin;
        });
    }

    private function findOwnedInvite(int $id, VendorAdmin $actor): VendorAdminInvite
    {
        $invite = $this->inviteRepository->lockOwned((int) $actor->vendor_id, $id);

        if ($invite === null) {
            throw new ModelNotFoundException;
        }

        return $invite;
    }

    private function inviter(int $actorId, int $vendorId, int $tenantId): VendorAdmin
    {
        $this->privilegePolicy->lockWorkspace($vendorId, $tenantId);

        return $this->privilegePolicy->currentActor($actorId, $vendorId, 'vendor-staff.create', $tenantId);
    }

    private function grantedRole(?int $id, VendorAdmin $actor): ?VendorRole
    {
        if ($id === null) {
            return null;
        }

        $role = $this->roles->lockForVendor((int) $actor->vendor_id, $id);
        if ($role === null) {
            throw ValidationException::withMessages(['role_id' => __('vendoradmin::app.vendor.vendor_staff.invite.invalid-role')]);
        }
        $this->privilegePolicy->assertCanAssignRole($actor, $role);

        return $role;
    }

    private function grantFingerprint(?VendorRole $role): string
    {
        $permissions = array_values(array_unique($role?->permissions ?? []));
        sort($permissions);

        return hash('sha256', json_encode([$role?->id, $role?->permission_type->value, $permissions], JSON_THROW_ON_ERROR));
    }

    private function assertEmailAvailable(string $email): void
    {
        if ($this->staff->emailInUse($email)) {
            throw ValidationException::withMessages(['email' => __('vendoradmin::app.vendor.vendor_staff.invite.already-staff')]);
        }
    }

    private function audit(string $event, VendorAdminInvite $invite, VendorAdmin $actor): void
    {
        $properties = $invite->only(['vendor_id', 'origin_tenant_id', 'role_id']);
        DB::afterCommit(fn () => activity('vendor-staff-invite')->performedOn($invite)->causedBy($actor)
            ->event($event)->withProperties($properties)->log('vendor-staff-invite.'.$event));
    }

    /**
     * @return array{0: string, 1: string} [plaintext token, sha256 hash]
     */
    private function generateToken(): array
    {
        $token = Str::random(64);

        return [$token, hash('sha256', $token)];
    }

    private function sendInviteEmail(VendorAdminInvite $invite, string $token, VendorAdmin $actor): void
    {
        Notification::route('mail', $invite->email)->notify(
            new VendorAdminInviteNotification(
                $actor->vendor?->name ?? '',
                $token,
                self::EXPIRES_IN_HOURS
            )
        );
    }
}
