<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorAdminInvite;

interface VendorAdminInviteServiceInterface
{
    public function listInvites(int $vendorId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * @param  array{email: string, role_id: ?int}  $data
     *
     * @throws \Exception
     */
    public function invite(array $data, VendorAdmin $actor, int $tenantId): VendorAdminInvite;

    /**
     * @throws \Exception
     */
    public function resend(int $id, VendorAdmin $actor, int $tenantId): VendorAdminInvite;

    /**
     * @throws \Exception
     */
    public function revoke(int $id, VendorAdmin $actor): bool;

    /**
     * @param  array{name: string, password: string}  $data
     *
     * @throws \Exception
     */
    public function accept(string $token, array $data): VendorAdmin;
}
