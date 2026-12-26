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
        return $this->model->where('vendor_id', $vendorId)->filter($filters)->orderBy('created_at', 'desc');
    }

    /**
     * Looked up by the deterministic (sha256) hash of the raw token —
     * never by the plaintext token itself, which is never persisted.
     */
    public function findByTokenHash(string $tokenHash): ?VendorAdminInvite
    {
        return $this->model->where('token_hash', $tokenHash)->first();
    }
}
