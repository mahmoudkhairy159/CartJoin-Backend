<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\VendorAdmin\App\Models\VendorAdminInvite;

interface VendorAdminInviteRepositoryInterface extends CrudRepositoryInterface
{
    public function getAllForVendor(int $vendorId, array $filters = []): Builder;

    public function lockOpen(int $vendorId, string $email): ?VendorAdminInvite;

    public function lockOwned(int $vendorId, int $inviteId): ?VendorAdminInvite;

    public function vendorForToken(string $tokenHash): ?int;

    public function lockByToken(int $vendorId, string $tokenHash): ?VendorAdminInvite;

    public function persist(VendorAdminInvite $invite, array $changes): void;
}
