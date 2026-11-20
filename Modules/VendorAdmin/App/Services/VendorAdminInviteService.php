<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Services;

use App\Support\ApiPagination;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\VendorAdmin\App\Contracts\VendorAdminInviteServiceInterface;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorAdminInvite;
use Modules\VendorAdmin\App\Models\VendorRole;
use Modules\VendorAdmin\App\Notifications\VendorAdminInviteNotification;
use Modules\VendorAdmin\App\Repositories\VendorAdminInviteRepository;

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
        private readonly VendorAdminInviteRepository $inviteRepository,
        private readonly VendorAdminPrivilegePolicy $privilegePolicy,
    ) {}

    public function listInvites(int $vendorId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->inviteRepository->getAllForVendor($vendorId, $filters)->paginate(ApiPagination::limit($perPage));
    }

    public function invite(array $data, VendorAdmin $actor): VendorAdminInvite
    {
        $vendorId = (int) $actor->vendor_id;
        $email = strtolower(trim($data['email']));
        $roleId = isset($data['role_id']) ? (int) $data['role_id'] : null;

        if (VendorAdmin::where('vendor_id', $vendorId)->where('email', $email)->exists()) {
            throw new Exception(__('vendoradmin::app.vendor.vendor_staff.invite.already-staff'));
        }

        $role = null;
        if ($roleId !== null) {
            $role = VendorRole::query()->where('vendor_id', $vendorId)->find($roleId);
            if ($role === null) {
                throw new Exception(__('vendoradmin::app.vendor.vendor_staff.invite.invalid-role'));
            }
            // SEC-001: an actor cannot invite someone into a role beyond
            // their own grant ceiling.
            $this->privilegePolicy->assertCanAssignRole($actor, $role);
        }

        return DB::transaction(function () use ($vendorId, $email, $roleId, $actor) {
            // Re-inviting an email with a still-pending invite refreshes it
            // in place instead of accumulating duplicate rows.
            $invite = VendorAdminInvite::query()
                ->where('vendor_id', $vendorId)
                ->where('email', $email)
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->first();

            [$token, $tokenHash] = $this->generateToken();

            $payload = [
                'vendor_id' => $vendorId,
                'email' => $email,
                'role_id' => $roleId,
                'token_hash' => $tokenHash,
                'expires_at' => now()->addHours(self::EXPIRES_IN_HOURS),
                'accepted_at' => null,
                'revoked_at' => null,
                'invited_by_id' => $actor->id,
                'invited_by_type' => VendorAdmin::class,
            ];

            if ($invite !== null) {
                $invite->update($payload);
            } else {
                $invite = $this->inviteRepository->createOne($payload);
            }

            $this->sendInviteEmail($invite, $token, $actor);

            return $invite;
        });
    }

    public function resend(int $id, VendorAdmin $actor): VendorAdminInvite
    {
        $invite = $this->findOwnedInvite($id, $actor);

        if ($invite->accepted_at !== null) {
            throw new Exception(__('vendoradmin::app.vendor.vendor_staff.invite.already-accepted'));
        }

        if ($invite->role_id !== null) {
            $role = VendorRole::query()->find($invite->role_id);
            if ($role !== null) {
                $this->privilegePolicy->assertCanAssignRole($actor, $role);
            }
        }

        [$token, $tokenHash] = $this->generateToken();

        $invite->update([
            'token_hash' => $tokenHash,
            'expires_at' => now()->addHours(self::EXPIRES_IN_HOURS),
            'revoked_at' => null,
        ]);

        $this->sendInviteEmail($invite, $token, $actor);

        return $invite->refresh();
    }

    public function revoke(int $id, VendorAdmin $actor): bool
    {
        $invite = $this->findOwnedInvite($id, $actor);

        if ($invite->accepted_at !== null) {
            throw new Exception(__('vendoradmin::app.vendor.vendor_staff.invite.already-accepted'));
        }

        return (bool) $invite->update(['revoked_at' => now()]);
    }

    public function accept(string $token, array $data): VendorAdmin
    {
        $tokenHash = hash('sha256', $token);

        return DB::transaction(function () use ($tokenHash, $data) {
            // Row-locked so two concurrent acceptances of the same token
            // cannot both pass the accepted_at/revoked_at/expiry checks.
            $invite = VendorAdminInvite::query()
                ->where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if ($invite === null) {
                throw new Exception(__('vendoradmin::app.vendor.vendor_staff.invite.invalid-token'));
            }

            if ($invite->accepted_at !== null) {
                throw new Exception(__('vendoradmin::app.vendor.vendor_staff.invite.already-accepted'));
            }

            if ($invite->revoked_at !== null) {
                throw new Exception(__('vendoradmin::app.vendor.vendor_staff.invite.revoked'));
            }

            if ($invite->expires_at === null || $invite->expires_at->isPast()) {
                throw new Exception(__('vendoradmin::app.vendor.vendor_staff.invite.expired'));
            }

            if (VendorAdmin::where('vendor_id', $invite->vendor_id)->where('email', $invite->email)->exists()) {
                throw new Exception(__('vendoradmin::app.vendor.vendor_staff.invite.already-staff'));
            }

            $vendorAdmin = VendorAdmin::create([
                'vendor_id' => $invite->vendor_id,
                'role_id' => $invite->role_id,
                'name' => $data['name'],
                'email' => $invite->email,
                'password' => $data['password'],
                'is_active' => 1,
                'is_owner' => 0,
            ]);

            $invite->update(['accepted_at' => now()]);

            return $vendorAdmin;
        });
    }

    private function findOwnedInvite(int $id, VendorAdmin $actor): VendorAdminInvite
    {
        $invite = $this->inviteRepository->getAllForVendor((int) $actor->vendor_id)->find($id);

        if ($invite === null) {
            throw new Exception(__('basemodule::app.not-found'));
        }

        return $invite;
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
