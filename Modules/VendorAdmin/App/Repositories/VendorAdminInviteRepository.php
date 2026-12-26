<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\VendorAdmin\App\Contracts\VendorAdminInviteRepositoryInterface;
use Modules\VendorAdmin\App\Models\VendorAdminInvite;

class VendorAdminInviteRepository extends CustomBaseRepository implements VendorAdminInviteRepositoryInterface
{
    public function model(): string
    {
        return VendorAdminInvite::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function getAllForVendor(int $vendorId, array $filters = []): Builder
    {
        return $this->model->where('vendor_id', $vendorId)
            ->with(['role' => fn ($role) => $role->where('vendor_id', $vendorId)->select(['id', 'vendor_id'])])
            ->filter($filters)->orderBy('created_at', 'desc');
    }

    public function lockOpen(int $vendorId, string $email): ?VendorAdminInvite
    {
        return VendorAdminInvite::query()->where('vendor_id', $vendorId)->where('email', $email)
            ->whereNull('accepted_at')->whereNull('revoked_at')->lockForUpdate()->first();
    }

    public function lockOwned(int $vendorId, int $inviteId): ?VendorAdminInvite
    {
        return VendorAdminInvite::query()->where('vendor_id', $vendorId)->lockForUpdate()->find($inviteId);
    }

    public function vendorForToken(string $tokenHash): ?int
    {
        $id = VendorAdminInvite::query()->where('token_hash', $tokenHash)->value('vendor_id');

        return $id === null ? null : (int) $id;
    }

    public function lockByToken(int $vendorId, string $tokenHash): ?VendorAdminInvite
    {
        return VendorAdminInvite::query()->where('vendor_id', $vendorId)->where('token_hash', $tokenHash)
            ->lockForUpdate()->first();
    }

    public function persist(VendorAdminInvite $invite, array $changes): void
    {
        if (! $invite->fill($changes)->save()) {
            throw new \RuntimeException('Vendor staff invitation was not saved.');
        }
    }
}
